<?php

namespace App\Services\Installation;

use App\Models\Admin;
use App\Models\CompanySetting;
use App\Support\Installation\InstallRequirements;
use App\Support\Installation\InstallationState;
use App\Support\Installation\InstallerEnvironmentWriter;
use App\Support\Installation\InstallerException;
use Illuminate\Database\ConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PDO;
use PDOException;
use RuntimeException;

class Installer
{
    public function __construct(
        private readonly InstallationState $installationState,
        private readonly InstallerEnvironmentWriter $environmentWriter,
        private readonly InstallRequirements $requirements,
    ) {
    }

    /**
     * @param  array<string, string>  $input
     */
    public function install(array $input): ?string
    {
        if ($this->installationState->isInstalled()) {
            throw new InstallerException('Cette application est déjà installée.');
        }

        $runningTests = app()->environment('testing');
        $failedChecks = $this->requirements->failedRequiredChecks();
        if ($failedChecks !== []) {
            throw new InstallerException('Corrigez les prérequis signalés avant de poursuivre.');
        }

        $lockPath = (string) config('installer.installing_lock_path', storage_path('app/installing.lock'));
        $lockDirectory = dirname($lockPath);
        if (! is_dir($lockDirectory) && ! mkdir($lockDirectory, 0750, true) && ! is_dir($lockDirectory)) {
            throw new InstallerException('Impossible de préparer le verrou d’installation.');
        }

        $lock = fopen($lockPath, 'x');
        if ($lock === false) {
            throw new InstallerException('Une installation est déjà en cours. Réessayez dans quelques instants.');
        }

        try {
            $database = $this->databaseSettings($input);
            $this->testDatabaseConnection($database);
            $this->applyDatabaseConfiguration($database);
            $this->assertDatabaseIsEmpty();

            $this->environmentWriter->write($this->environmentValues($input, $database));
            $this->applyApplicationConfiguration($input);
            $this->runMigrations();

            DB::transaction(function () use ($input): void {
                Admin::query()->create([
                    'name_admin' => $input['admin_name'],
                    'first_name_admin' => $input['admin_first_name'],
                    'email_admin' => $input['admin_email'],
                    'number_phone_admin' => $input['admin_phone'],
                    'post_admin' => 'Administrateur',
                    'password_admin' => $input['admin_password'],
                ]);

                CompanySetting::query()->create([
                    'company_name' => $input['company_name'],
                    'attendance_timezone' => $input['app_timezone'],
                ]);
            });

            $storageWarning = $runningTests ? null : $this->createStorageLink();
            $this->installationState->markInstalled();

            return $storageWarning;
        } finally {
            fclose($lock);
            if (is_file($lockPath) && ! unlink($lockPath)) {
                Log::warning('Could not remove the temporary installation lock.');
            }
        }
    }

    /**
     * @param  array<string, string>  $input
     * @return array<string, string>
     */
    private function databaseSettings(array $input): array
    {
        if ($input['db_connection'] === 'sqlite') {
            if (! extension_loaded('pdo_sqlite')) {
                throw new InstallerException('Le pilote PDO SQLite n’est pas installé sur ce serveur.');
            }

            $path = (string) config('database.connections.sqlite.database', database_path('database.sqlite'));
            if ($path === '' || $path === ':memory:') {
                $path = $path !== '' ? $path : database_path('database.sqlite');
            }

            if ($path !== ':memory:' && ! is_file($path)) {
                $databaseFile = fopen($path, 'x');
                if ($databaseFile === false) {
                    throw new InstallerException('Impossible de créer le fichier SQLite. Vérifiez les permissions du dossier database/.');
                }
                fclose($databaseFile);

                if (! chmod($path, 0600)) {
                    if (! unlink($path)) {
                        Log::warning('Could not remove a SQLite file after a permissions failure.');
                    }

                    throw new InstallerException('Impossible de sécuriser le fichier SQLite.');
                }
            }

            return [
                'driver' => 'sqlite',
                'database' => $path,
                'host' => '',
                'port' => '',
                'username' => '',
                'password' => '',
            ];
        }

        if (! extension_loaded('pdo_mysql')) {
            throw new InstallerException('Le pilote PDO MySQL n’est pas installé sur ce serveur.');
        }

        return [
            'driver' => 'mysql',
            'database' => $input['db_database'],
            'host' => $input['db_host'],
            'port' => $input['db_port'],
            'username' => $input['db_username'],
            'password' => $input['db_password'] ?? '',
        ];
    }

    /**
     * @param  array<string, string>  $database
     */
    private function testDatabaseConnection(array $database): void
    {
        try {
            if ($database['driver'] === 'sqlite') {
                new PDO('sqlite:'.$database['database'], options: [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
            } else {
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                    $database['host'],
                    $database['port'],
                    $database['database']
                );
                $pdo = new PDO($dsn, $database['username'], $database['password'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
                $pdo->query('SELECT 1');
            }
        } catch (PDOException $exception) {
            Log::warning('Installer database connection test failed.');
            throw new InstallerException('Connexion impossible à la base. Vérifiez le pilote, le serveur, le nom de la base et les identifiants.');
        }
    }

    /**
     * @param  array<string, string>  $database
     */
    private function applyDatabaseConfiguration(array $database): void
    {
        if ($database['driver'] === 'sqlite') {
            config([
                'database.connections.sqlite.url' => null,
                'database.connections.sqlite.database' => $database['database'],
            ]);
        } else {
            config([
                'database.connections.mysql.url' => null,
                'database.connections.mysql.host' => $database['host'],
                'database.connections.mysql.port' => $database['port'],
                'database.connections.mysql.database' => $database['database'],
                'database.connections.mysql.username' => $database['username'],
                'database.connections.mysql.password' => $database['password'],
            ]);
        }

        config(['database.default' => $database['driver']]);
        DB::purge('sqlite');
        DB::purge('mysql');
        DB::setDefaultConnection($database['driver']);
    }

    private function assertDatabaseIsEmpty(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        try {
            $tables = array_diff(Schema::getTableListing(), ['migrations']);
        } catch (ConnectionException|QueryException|PDOException) {
            throw new InstallerException('Impossible de vérifier le contenu de la base sélectionnée.');
        }

        if ($tables !== []) {
            throw new InstallerException('La base sélectionnée contient déjà des tables. Choisissez une base vide pour éviter toute perte de données.');
        }

        if (Schema::hasTable('migrations') && DB::table('migrations')->exists()) {
            throw new InstallerException('Cette base contient déjà des migrations. Utilisez une base vide ou la procédure de mise à jour.');
        }
    }

    /**
     * @param  array<string, string>  $input
     * @param  array<string, string>  $database
     * @return array<string, string>
     */
    private function environmentValues(array $input, array $database): array
    {
        return [
            'APP_NAME' => $input['app_name'],
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => rtrim($input['app_url'], '/'),
            'APP_LOCALE' => $input['app_locale'],
            'APP_FALLBACK_LOCALE' => 'fr',
            'APP_TIMEZONE' => $input['app_timezone'],
            'DB_CONNECTION' => $database['driver'],
            'DB_URL' => '',
            'DB_HOST' => $database['host'],
            'DB_PORT' => $database['port'],
            'DB_DATABASE' => $database['database'],
            'DB_USERNAME' => $database['username'],
            'DB_PASSWORD' => $database['password'],
            'SESSION_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'sync',
        ];
    }

    /**
     * @param  array<string, string>  $input
     */
    private function applyApplicationConfiguration(array $input): void
    {
        config([
            'app.name' => $input['app_name'],
            'app.env' => 'production',
            'app.debug' => false,
            'app.url' => rtrim($input['app_url'], '/'),
            'app.locale' => $input['app_locale'],
            'app.timezone' => $input['app_timezone'],
            'session.driver' => 'file',
            'cache.default' => 'file',
            'queue.default' => 'sync',
        ]);
    }

    private function runMigrations(): void
    {
        try {
            $exitCode = Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
        } catch (ConnectionException|QueryException|PDOException $exception) {
            Log::error('Installer migrations failed.');
            throw new InstallerException('Les migrations ont échoué. Vérifiez les journaux du serveur et les permissions de la base.');
        }

        if ($exitCode !== 0) {
            Log::error('Installer migrations returned a non-zero exit code.');
            throw new InstallerException('Les migrations ont échoué. Vérifiez les journaux du serveur.');
        }
    }

    private function createStorageLink(): ?string
    {
        $link = public_path('storage');
        $target = storage_path('app/public');

        if (is_link($link) && realpath($link) === realpath($target)) {
            return null;
        }

        if (file_exists($link)) {
            return 'Le chemin public/storage existe déjà mais ne pointe pas vers le stockage Laravel. Corrigez-le pour activer les fichiers publics.';
        }

        try {
            $exitCode = Artisan::call('storage:link');
        } catch (RuntimeException) {
            return 'Le lien public/storage n’a pas pu être créé. Lancez php artisan storage:link ou créez le lien manuellement.';
        }

        return $exitCode === 0
            ? null
            : 'Le lien public/storage n’a pas pu être créé. Lancez php artisan storage:link ou créez le lien manuellement.';
    }
}
