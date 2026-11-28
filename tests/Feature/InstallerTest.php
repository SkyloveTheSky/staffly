<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    private string $temporaryDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryDirectory = sys_get_temp_dir().'/management-installer-'.bin2hex(random_bytes(6));
        mkdir($this->temporaryDirectory, 0700, true);

        $databasePath = $this->temporaryDirectory.'/installer.sqlite';
        touch($databasePath);

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $databasePath,
            'installer.environment_path' => $this->temporaryDirectory.'/.env',
            'installer.installed_lock_path' => $this->temporaryDirectory.'/installed.lock',
            'installer.installing_lock_path' => $this->temporaryDirectory.'/installing.lock',
        ]);

        DB::purge('sqlite');

        file_put_contents($this->temporaryDirectory.'/.env', "APP_KEY=\"base64:".base64_encode(random_bytes(32))."\"\n");
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        foreach (glob($this->temporaryDirectory.'/*') ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        foreach (glob($this->temporaryDirectory.'/.*') ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        rmdir($this->temporaryDirectory);

        parent::tearDown();
    }

    public function test_uninstalled_routes_send_visitors_to_the_installer(): void
    {
        $this->get('/')->assertRedirect('/install');
    }

    public function test_installer_page_does_not_require_migrations(): void
    {
        $this->withServerVariables(['DOCUMENT_ROOT' => public_path()])
            ->get('/install')
            ->assertOk()
            ->assertSee('Installation de Gestion RH')
            ->assertSee('SQLite (fichier local)');
    }

    public function test_install_creates_the_first_admin_and_locks_the_wizard(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required for this installation test.');
        }

        $response = $this->withServerVariables(['DOCUMENT_ROOT' => public_path()])
            ->post('/install', [
                'app_name' => 'Gestion RH Test',
                'app_url' => 'https://rh.example.test',
                'app_locale' => 'fr',
                'app_timezone' => 'Indian/Antananarivo',
                'db_connection' => 'sqlite',
                'company_name' => 'Entreprise de test',
                'admin_name' => 'Admin',
                'admin_first_name' => 'Test',
                'admin_email' => 'admin@example.test',
                'admin_phone' => '+261 000 00 000',
                'admin_password' => 'VerySecureTestPassword123!',
                'admin_password_confirmation' => 'VerySecureTestPassword123!',
            ]);

        $this->assertSame(
            '/install/complete',
            parse_url((string) $response->headers->get('Location'), PHP_URL_PATH),
            'Unexpected installer redirect. Errors: '.json_encode($response->baseResponse->getSession()->get('errors'))
        );
        $this->assertDatabaseHas('admins', ['email_admin' => 'admin@example.test']);
        $this->assertDatabaseHas('company_settings', ['company_name' => 'Entreprise de test']);

        $admin = Admin::query()->where('email_admin', 'admin@example.test')->firstOrFail();
        $this->assertTrue($admin->checkPassword('VerySecureTestPassword123!'));
        $this->assertFileExists($this->temporaryDirectory.'/installed.lock');

        $this->get('/install')->assertNotFound();
    }

    public function test_validation_errors_do_not_flash_database_or_admin_passwords(): void
    {
        $this->withServerVariables(['DOCUMENT_ROOT' => public_path()])
            ->from('/install')
            ->post('/install', [
                'app_name' => 'Gestion RH Test',
                'app_url' => 'https://rh.example.test',
                'app_locale' => 'fr',
                'app_timezone' => 'Indian/Antananarivo',
                'db_connection' => 'sqlite',
                'db_password' => 'database-secret',
                'company_name' => 'Entreprise de test',
                'admin_name' => 'Admin',
                'admin_first_name' => 'Test',
                'admin_email' => 'admin@example.test',
                'admin_phone' => '+261 000 00 000',
                'admin_password' => 'weak',
                'admin_password_confirmation' => 'weak',
            ])
            ->assertRedirect('/install')
            ->assertSessionHasErrors('admin_password');

        $oldInput = session()->get('_old_input', []);
        $this->assertArrayNotHasKey('db_password', $oldInput);
        $this->assertArrayNotHasKey('admin_password', $oldInput);
        $this->assertArrayNotHasKey('admin_password_confirmation', $oldInput);
    }

    public function test_first_web_request_creates_a_unique_environment_key(): void
    {
        $basePath = $this->temporaryDirectory.'/fresh-project';
        mkdir($basePath.'/storage/app', 0700, true);
        copy(base_path('.env.example'), $basePath.'/.env.example');

        $prepareInstaller = require base_path('bootstrap/prepare-installer.php');
        $prepareInstaller($basePath);

        $environment = file_get_contents($basePath.'/.env');
        $this->assertIsString($environment);
        $this->assertMatchesRegularExpression('/^APP_KEY="base64:[A-Za-z0-9+\/=]+"$/m', $environment);
        $this->assertStringContainsString('SESSION_DRIVER="file"', $environment);
        $this->assertStringContainsString('CACHE_STORE="file"', $environment);
        $this->assertStringContainsString('QUEUE_CONNECTION="sync"', $environment);
        $this->assertSame(0600, fileperms($basePath.'/.env') & 0777);

        unlink($basePath.'/.env');
        unlink($basePath.'/.env.example');
        rmdir($basePath.'/storage/app');
        rmdir($basePath.'/storage');
        rmdir($basePath);
    }
}
