<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Payroll;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardChartsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_employee_dashboard_charts_only_show_their_own_recent_activity(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-03 12:00:00', 'Indian/Antananarivo'));
        $employee = User::factory()->create();
        $otherEmployee = User::factory()->create();

        $this->createPunch($employee, '2027-02-24', 'in');
        $this->createPunch($employee, '2027-02-24', 'out');
        $this->createPunch($employee, '2027-02-26', 'in');
        $this->createPunch($otherEmployee, '2027-02-25', 'in');
        $this->createPunch($employee, '2027-01-10', 'in');

        $this->createPayroll($employee, 12, 2026, 150000, 'paid');
        $this->createPayroll($employee, 2, 2027, 160000, 'unpaid');
        $this->createPayroll($otherEmployee, 2, 2027, 999999, 'paid');
        $this->createPayroll($employee, 9, 2026, 120000, 'paid');

        $this->actingAs($employee)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('attendanceChartData', 8)
                ->where('attendanceChartData.6.week_start', '2027-02-22')
                ->where('attendanceChartData.6.days_with_punch', 2)
                ->where('attendanceChartData.7.days_with_punch', 0)
                ->has('payrollChartData', 6)
                ->where('payrollChartData.0.period', '2026-10')
                ->where('payrollChartData.0.net_to_pay', null)
                ->where('payrollChartData.2.net_to_pay', 150000.0)
                ->where('payrollChartData.2.payment_status', 'paid')
                ->where('payrollChartData.4.net_to_pay', 160000.0)
                ->where('payrollChartData.4.payment_status', 'unpaid')
            );
    }

    private function createPunch(User $user, string $date, string $type): void
    {
        AttendancePunch::query()->create([
            'user_id' => $user->id,
            'date' => $date,
            'slot' => 'morning',
            'type' => $type,
            'punched_at' => $date.' 08:00:00',
            'latitude' => -18.8792,
            'longitude' => 47.5079,
            'distance_m' => 10,
        ]);
    }

    private function createPayroll(User $user, int $month, int $year, float $netToPay, string $status): void
    {
        Payroll::query()->create([
            'user_id' => $user->id,
            'period_month' => $month,
            'period_year' => $year,
            'net_to_pay' => $netToPay,
            'payment_status' => $status,
        ]);
    }
}
