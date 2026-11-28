<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Services\Files\FileVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FileVaultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_admin_home_has_three_blocks_without_disk_root(): void
    {
        $this->actingAdmin();

        $this->get('/admin/files')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Files/Index')
                ->where('view', 'home')
                ->has('employees')
                ->has('recent')
                ->where('area', null)
            );
    }

    public function test_employee_home_has_three_boxes(): void
    {
        $user = $this->employee();

        $this->actingAs($user)
            ->get('/files')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Files/Index')
                ->where('area', null)
                ->has('boxes', 3)
                ->where('canWrite', false)
            );
    }

    public function test_employee_upload_notifies_admins(): void
    {
        $user = $this->employee();

        $this->actingAs($user)
            ->post('/files/upload', [
                'file' => UploadedFile::fake()->create('cin.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect('/files?area=documents');

        $this->assertDatabaseHas('platform_notifications', [
            'audience' => 'admin',
            'type' => 'file',
        ]);
        Storage::disk('public')->assertExists($user->employeeFolder().'/documents/cin.pdf');
    }

    public function test_admin_deposit_notifies_employee(): void
    {
        $admin = $this->actingAdmin();
        $user = $this->employee();

        $this->post('/admin/files/upload', [
            'view' => 'employee',
            'user_id' => $user->id,
            'section' => 'hr',
            'file' => UploadedFile::fake()->create('contrat.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $this->assertDatabaseHas('platform_notifications', [
            'audience' => 'user',
            'user_id' => $user->id,
            'type' => 'file',
        ]);
        $this->assertDatabaseHas('file_activities', [
            'actor_type' => 'admin',
            'user_id' => $user->id,
            'area' => 'hr',
            'file_name' => 'contrat.pdf',
        ]);
        Storage::disk('public')->assertExists($user->employeeFolder().'/hr/contrat.pdf');
        $this->assertNotNull($admin);
    }

    public function test_employee_cannot_delete_payslip(): void
    {
        $user = $this->employee();
        $vault = app(FileVault::class);
        $dir = $vault->employeeAreaPath($user, FileVault::PAYROLLS);
        Storage::disk('public')->put($dir.'/FP_test.pdf', 'pdf');

        $this->actingAs($user)
            ->delete('/files', ['path' => $dir.'/FP_test.pdf'])
            ->assertForbidden();
    }

    public function test_admin_cannot_delete_payslip(): void
    {
        $this->actingAdmin();
        $user = $this->employee();
        $vault = app(FileVault::class);
        $dir = $vault->employeeAreaPath($user, FileVault::PAYROLLS);
        Storage::disk('public')->put($dir.'/FP_test.pdf', 'pdf');

        $this->delete('/admin/files', [
            'path' => $dir.'/FP_test.pdf',
            'view' => 'employee',
            'user_id' => $user->id,
            'area' => 'payrolls',
        ])->assertForbidden();
    }

    public function test_mkdir_is_rejected(): void
    {
        $this->actingAdmin();

        $this->from('/admin/files')
            ->post('/admin/files/mkdir', ['name' => 'secret'])
            ->assertRedirect('/admin/files')
            ->assertSessionHasErrors('name');
    }

    private function employee(): User
    {
        return User::query()->create([
            'first_name' => 'Andry',
            'last_name' => 'Rakoto',
            'email' => 'andry.files@example.com',
            'password' => 'password',
            'position' => 'RH',
            'salary_base' => 1000000,
        ]);
    }

    private function actingAdmin(): Admin
    {
        $admin = Admin::query()->create([
            'name_admin' => 'Brandon',
            'first_name_admin' => 'Villanova',
            'email_admin' => 'admin.files@example.com',
            'password_admin' => 'password',
            'post_admin' => 'RH',
            'number_phone_admin' => '0340000001',
        ]);

        $this->withSession([
            'admin_logged_in' => true,
            'admin_id' => $admin->id,
        ]);

        return $admin;
    }
}
