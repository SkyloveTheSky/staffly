<?php

namespace App\Support\Installation;

use Illuminate\Support\Facades\Log;

class InstallerEnvironmentWriter
{
    /**
     * @param  array<string, string>  $values
     */
    public function write(array $values): void
    {
        $path = (string) config('installer.environment_path', base_path('.env'));
        if (is_link($path)) {
            throw new InstallerException('Le fichier .env ne peut pas être un lien symbolique.');
        }

        if (! is_file($path) || ! is_readable($path) || ! is_writable($path)) {
            throw new InstallerException('Le fichier .env doit exister et être accessible en lecture et écriture.');
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new InstallerException('Impossible de lire le fichier .env.');
        }

        foreach ($values as $key => $value) {
            if (str_contains($value, "\n") || str_contains($value, "\r")) {
                throw new InstallerException('Une valeur de configuration contient un retour à la ligne invalide.');
            }

            $formattedValue = '"'.str_replace(
                ['\\', '"', '$'],
                ['\\\\', '\\"', '\\$'],
                $value
            ).'"';
            $pattern = '/^'.preg_quote($key, '/').'=[^\r\n]*/m';
            $replacement = $key.'='.$formattedValue;

            if (preg_match($pattern, $contents)) {
                $contents = preg_replace_callback(
                    $pattern,
                    static fn (array $matches): string => $replacement,
                    $contents,
                    1
                );
            } else {
                $contents = rtrim($contents).PHP_EOL.$replacement.PHP_EOL;
            }
        }

        $temporaryPath = $path.'.tmp.'.bin2hex(random_bytes(8));
        if (file_put_contents($temporaryPath, $contents, LOCK_EX) === false) {
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                throw new InstallerException('Impossible de nettoyer le fichier temporaire de configuration.');
            }

            throw new InstallerException('Impossible d’écrire le fichier de configuration.');
        }

        if (! chmod($temporaryPath, 0600) || ! rename($temporaryPath, $path)) {
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                Log::warning('Could not remove a temporary application environment file.');
            }

            throw new InstallerException('Impossible d’enregistrer le fichier .env de façon sécurisée.');
        }
    }
}
