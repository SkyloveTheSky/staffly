<?php

namespace App\Support\Installation;

use App\Models\Admin;
use Illuminate\Database\ConnectionException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PDOException;

class InstallationState
{
    public function isInstalled(): bool
    {
        if (is_file($this->lockPath())) {
            return true;
        }

        try {
            $installed = Schema::hasTable('admins') && Admin::query()->exists();
        } catch (ConnectionException|QueryException|PDOException $exception) {
            Log::notice('Could not determine whether the application is installed.');

            return false;
        }

        if ($installed && ! app()->environment('testing')) {
            try {
                $this->markInstalled();
            } catch (InstallerException) {
                Log::warning('Could not save an installation lock for an existing installation.');
            }
        }

        return $installed;
    }

    public function markInstalled(): void
    {
        $directory = dirname($this->lockPath());
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new InstallerException('Impossible de créer le verrou d’installation.');
        }

        $lockPath = $this->lockPath();
        if (file_put_contents($lockPath, gmdate(DATE_ATOM), LOCK_EX) === false) {
            throw new InstallerException('Impossible de verrouiller l’installation.');
        }

        if (! chmod($lockPath, 0600)) {
            unlink($lockPath);
            throw new InstallerException('Impossible de sécuriser le verrou d’installation.');
        }
    }

    public function lockPath(): string
    {
        return (string) config('installer.installed_lock_path', storage_path('app/installed.lock'));
    }
}
