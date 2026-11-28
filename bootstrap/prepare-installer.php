<?php

return static function (string $basePath): void {
    $envPath = $basePath.'/.env';
    $installedPath = $basePath.'/storage/app/installed.lock';
    $environmentKey = getenv('APP_KEY');

    if (! is_file($envPath) && is_file($installedPath)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Installation is locked, but the .env file is missing. Restore the application configuration from backup.';
        exit;
    }

    $isNewEnvironment = ! is_file($envPath);
    if ($isNewEnvironment) {
        $examplePath = $basePath.'/.env.example';
        if (! is_file($examplePath) || ! is_readable($examplePath)) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Cannot start installation: .env.example is missing or unreadable.';
            exit;
        }

        $contents = file_get_contents($examplePath);
    } else {
        $contents = file_get_contents($envPath);
    }

    if ($contents === false) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Cannot read the application environment configuration.';
        exit;
    }

    preg_match('/^APP_KEY\s*=\s*(.*)$/m', $contents, $keyMatch);
    $existingKey = trim($keyMatch[1] ?? '', " \t\n\r\0\x0B\"'");
    $needsKey = $existingKey === '' && ($environmentKey === false || $environmentKey === '');
    if ($needsKey && is_file($installedPath)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Installation is locked, but APP_KEY is missing. Restore the original .env from backup instead of generating a new key.';
        exit;
    }

    if (! $isNewEnvironment && ! $needsKey) {
        return;
    }

    $lockPath = $basePath.'/.env.bootstrap.lock';
    $lock = fopen($lockPath, 'x');
    if ($lock === false) {
        if (is_file($envPath) && ! $needsKey && ! $isNewEnvironment) {
            return;
        }

        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Installation is being initialized. Reload this page in a few seconds.';
        exit;
    }

    $writeFailure = null;
    try {
        $values = [
            'APP_KEY' => $environmentKey !== false && $environmentKey !== ''
                ? $environmentKey
                : 'base64:'.base64_encode(random_bytes(32)),
        ];

        if ($isNewEnvironment || $needsKey) {
            $values += [
                'APP_ENV' => 'production',
                'APP_DEBUG' => 'false',
                'APP_LOCALE' => 'fr',
                'APP_FALLBACK_LOCALE' => 'fr',
                'APP_TIMEZONE' => 'Indian/Antananarivo',
                'SESSION_DRIVER' => 'file',
                'CACHE_STORE' => 'file',
                'QUEUE_CONNECTION' => 'sync',
            ];
        }

        foreach ($values as $key => $value) {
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
                    static fn (): string => $replacement,
                    $contents,
                    1
                );
            } else {
                $contents = rtrim($contents).PHP_EOL.$replacement.PHP_EOL;
            }
        }

        $temporaryPath = $envPath.'.tmp.'.bin2hex(random_bytes(8));
        if (file_put_contents($temporaryPath, $contents, LOCK_EX) === false) {
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                error_log('Could not remove the incomplete environment configuration file.');
            }
            $writeFailure = 'Cannot write the application environment configuration.';
        } elseif (! chmod($temporaryPath, 0600) || ! rename($temporaryPath, $envPath)) {
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                error_log('Could not remove a temporary environment configuration file.');
            }
            $writeFailure = 'Cannot securely save the application environment configuration.';
        }
    } finally {
        fclose($lock);
        if (is_file($lockPath) && ! unlink($lockPath)) {
            error_log('Could not remove the temporary environment bootstrap lock.');
        }
    }

    if ($writeFailure !== null) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $writeFailure;
        exit;
    }
};
