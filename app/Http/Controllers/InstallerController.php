<?php

namespace App\Http\Controllers;

use App\Services\Installation\Installer;
use App\Support\Installation\InstallRequirements;
use App\Support\Installation\InstallationState;
use App\Support\Installation\InstallerException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InstallerController extends Controller
{
    public function index(InstallationState $installationState, InstallRequirements $requirements): View
    {
        abort_if($installationState->isInstalled(), 404);

        $checks = $requirements->checks();

        return view('installer.index', [
            'checks' => $checks,
            'canInstall' => count(array_filter(
                $checks,
                static fn (array $check): bool => $check['required'] && ! $check['passed']
            )) === 0,
        ]);
    }

    public function store(
        Request $request,
        InstallationState $installationState,
        InstallRequirements $requirements,
        Installer $installer,
    ): RedirectResponse {
        abort_if($installationState->isInstalled(), 404);

        if ($requirements->failedRequiredChecks() !== []) {
            return back()
                ->withErrors(['preflight' => 'Corrigez les prérequis signalés avant de poursuivre.'])
                ->withInput($request->except(['db_password', 'admin_password', 'admin_password_confirmation']));
        }

        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:100'],
            'app_url' => ['required', 'url', 'regex:/^https?:\/\//i', 'max:255'],
            'app_locale' => ['required', Rule::in(['fr', 'en'])],
            'app_timezone' => ['required', 'timezone'],
            'db_connection' => ['required', Rule::in(['sqlite', 'mysql'])],
            'db_host' => ['required_if:db_connection,mysql', 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'db_port' => ['required_if:db_connection,mysql', 'nullable', 'integer', 'between:1,65535'],
            'db_database' => ['required_if:db_connection,mysql', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_$-]+$/'],
            'db_username' => ['required_if:db_connection,mysql', 'nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'db_password' => ['nullable', 'string', 'max:512', 'not_regex:/[\r\n]/'],
            'company_name' => ['required', 'string', 'max:255'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_first_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_phone' => ['required', 'string', 'max:30'],
            'admin_password' => ['required', 'string', 'min:12', 'confirmed'],
        ], [
            'admin_password.min' => 'Le mot de passe administrateur doit contenir au moins 12 caractères.',
            'admin_password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
        ]);

        if ($data['db_connection'] === 'mysql' && ! extension_loaded('pdo_mysql')) {
            return back()
                ->withErrors(['db_connection' => 'Le pilote PDO MySQL n’est pas installé sur ce serveur.'])
                ->withInput($request->except(['db_password', 'admin_password', 'admin_password_confirmation']));
        }

        if ($data['db_connection'] === 'sqlite' && ! extension_loaded('pdo_sqlite')) {
            return back()
                ->withErrors(['db_connection' => 'Le pilote PDO SQLite n’est pas installé sur ce serveur.'])
                ->withInput($request->except(['db_password', 'admin_password', 'admin_password_confirmation']));
        }

        try {
            $storageWarning = $installer->install($data);
        } catch (InstallerException $exception) {
            return back()
                ->withErrors(['installer' => $exception->getMessage()])
                ->withInput($request->except(['db_password', 'admin_password', 'admin_password_confirmation']));
        }

        return redirect()->route('installer.complete')->with('storage_warning', $storageWarning);
    }

    public function complete(InstallationState $installationState): View|RedirectResponse
    {
        if (! $installationState->isInstalled()) {
            return redirect()->route('installer.index');
        }

        return view('installer.complete', [
            'storageWarning' => session('storage_warning'),
        ]);
    }
}
