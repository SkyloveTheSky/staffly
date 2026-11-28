<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\LeaveRequest;
use App\Models\Payroll;
use App\Models\User;
use App\Services\Payroll\PayrollAssistant;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_unpaid_leave_is_not_confused_with_unpaid_slips(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-25 10:00:00', 'Indian/Antananarivo'));
        $user = $this->employee();
        LeaveRequest::query()->create([
            'user_id' => $user->id,
            'type' => LeaveRequest::TYPE_UNPAID,
            'start_date' => '2026-09-22',
            'end_date' => '2026-09-23',
            'start_slot' => 'morning',
            'end_slot' => 'afternoon',
            'days' => 2,
            'status' => LeaveRequest::STATUS_APPROVED,
        ]);

        $reply = app(PayrollAssistant::class)->ask('Congés non payés', '2026-09')['reply'];

        $this->assertStringContainsString('Jean Dupont', $reply);
        $this->assertStringContainsString('2 j', $reply);
        $this->assertStringNotContainsString('fiche(s) non payée', $reply);
    }

    public function test_summary_includes_overtime_and_unpaid_leave(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-25 10:00:00', 'Indian/Antananarivo'));
        $user = $this->employee();
        $this->payroll($user, [
            'overtime_hours' => 8,
            'overtime_amount' => 40000,
            'unpaid_leave_days' => 2,
            'unpaid_leave_amount' => 20000,
            'net_to_pay' => 250000,
            'cnaps_employer_amount' => 39000,
        ]);

        $reply = app(PayrollAssistant::class)->ask('Bilan de ce mois', '2026-09')['reply'];

        $this->assertStringContainsString('1 fiche', $reply);
        $this->assertStringContainsString('8 h', $reply);
        $this->assertStringContainsString('2 j', $reply);
        $this->assertStringContainsString('non payée', $reply);
    }

    public function test_lists_unpaid_slips(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-25 10:00:00', 'Indian/Antananarivo'));
        $this->payroll($this->employee());

        $reply = app(PayrollAssistant::class)->ask('Qui n’est pas payé ?', '2026-09')['reply'];

        $this->assertStringContainsString('Jean Dupont', $reply);
        $this->assertStringContainsString('non payée', $reply);
    }

    public function test_explains_employee_payslip(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-25 10:00:00', 'Indian/Antananarivo'));
        $user = $this->employee();
        $this->payroll($user, [
            'overtime_hours' => 4,
            'overtime_amount' => 20000,
            'unpaid_leave_days' => 1,
            'unpaid_leave_amount' => 10000,
        ]);

        $result = app(PayrollAssistant::class)->ask('Fiche de Jean', '2026-09');

        $this->assertStringContainsString('Jean Dupont', $result['reply']);
        $this->assertStringContainsString('4 h', $result['reply']);
        $this->assertSame('filter_employee', $result['actions'][0]['type'] ?? null);
        $this->assertSame($user->id, $result['actions'][0]['user_id'] ?? null);
    }

    public function test_english_unpaid_question(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-25 10:00:00', 'Indian/Antananarivo'));
        app()->setLocale('en');
        $this->payroll($this->employee());

        $reply = app(PayrollAssistant::class)->ask('Who is unpaid?', '2026-09')['reply'];

        $this->assertStringContainsString('Jean Dupont', $reply);
        $this->assertStringContainsString('unpaid', strtolower($reply));
        app()->setLocale('fr');
    }

    public function test_admin_can_ask_via_http(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-25 10:00:00', 'Indian/Antananarivo'));
        $admin = $this->admin();
        $this->payroll($this->employee());

        $this->withSession([
            'admin_logged_in' => true,
            'admin_id' => $admin->id,
        ])->postJson(route('admin.payrolls.assistant'), [
            'message' => 'Heures supplémentaires',
            'period' => '2026-09',
        ])->assertOk()->assertJsonStructure(['reply', 'actions']);
    }

    private function payroll(User $user, array $overrides = []): Payroll
    {
        return Payroll::query()->create(array_merge([
            'user_id' => $user->id,
            'period_month' => 9,
            'period_year' => 2026,
            'base_salary' => 300000,
            'prime_amount' => 0,
            'gross_salary' => 300000,
            'cnaps_rate' => 1,
            'assurance_rate' => 1,
            'cnaps_amount' => 3000,
            'assurance_amount' => 3000,
            'irsa_amount' => 0,
            'total_retenu' => 6000,
            'net_to_pay' => 294000,
            'payment_status' => 'unpaid',
            'payment_method' => 'virement',
        ], $overrides));
    }

    private function employee(array $overrides = []): User
    {
        return User::query()->create(array_merge([
            'first_name' => 'Jean',
            'last_name' => 'Dupont',
            'email' => 'jean.assistant@example.com',
            'password' => 'password',
            'position' => 'Chauffeur',
            'salary_base' => 300000,
        ], $overrides));
    }

    private function admin(): Admin
    {
        return Admin::query()->create([
            'name_admin' => 'Brandon',
            'first_name_admin' => 'Villanova',
            'email_admin' => 'admin.assistant@example.com',
            'password_admin' => 'password',
            'post_admin' => 'RH',
            'number_phone_admin' => '0340000000',
        ]);
    }
}
