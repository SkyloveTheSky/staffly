<?php

namespace App\Support\Installation;

class InstallRequirements
{
    /**
     * @return list<array{label: string, passed: bool, required: bool}>
     */
    public function checks(): array
    {
        $documentRoot = request()->server('DOCUMENT_ROOT');
        $documentRootIsPublic = is_string($documentRoot)
            && $documentRoot !== ''
            && realpath($documentRoot) !== false
            && realpath($documentRoot) === realpath(public_path());
        $environmentPath = (string) config('installer.environment_path', base_path('.env'));
        $environmentWritable = is_file($environmentPath)
            ? is_writable($environmentPath)
            : is_writable(dirname($environmentPath));

        return [
            ['label' => 'PHP 8.3 ou supérieur', 'passed' => PHP_VERSION_ID >= 80300, 'required' => true],
            ['label' => 'PDO et un pilote SQLite ou MySQL', 'passed' => extension_loaded('pdo')
                && (extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql')), 'required' => true],
            ['label' => 'Extensions PHP requises', 'passed' => $this->hasRequiredExtensions(), 'required' => true],
            ['label' => 'storage/ accessible en écriture', 'passed' => is_writable(storage_path()), 'required' => true],
            ['label' => 'bootstrap/cache accessible en écriture', 'passed' => is_writable(base_path('bootstrap/cache')), 'required' => true],
            ['label' => '.env accessible en écriture', 'passed' => $environmentWritable, 'required' => true],
            ['label' => 'Racine web configurée sur public/', 'passed' => $documentRootIsPublic, 'required' => true],
            ['label' => 'Liens symboliques disponibles', 'passed' => function_exists('symlink'), 'required' => false],
        ];
    }

    /**
     * @return list<array{label: string, passed: bool, required: bool}>
     */
    public function failedRequiredChecks(): array
    {
        return array_values(array_filter(
            $this->checks(),
            static fn (array $check): bool => $check['required'] && ! $check['passed']
        ));
    }

    private function hasRequiredExtensions(): bool
    {
        foreach (['ctype', 'fileinfo', 'mbstring', 'openssl', 'tokenizer', 'xml', 'dom'] as $extension) {
            if (! extension_loaded($extension)) {
                return false;
            }
        }

        return true;
    }
}
