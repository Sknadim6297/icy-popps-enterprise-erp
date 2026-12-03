<?php

/**
 * Load restricted MySQL test credentials from gitignored .env.mysql-testing
 * before PHPUnit boots the application.
 */
$envFile = dirname(__DIR__).DIRECTORY_SEPARATOR.'.env.mysql-testing';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

require dirname(__DIR__).'/vendor/autoload.php';
