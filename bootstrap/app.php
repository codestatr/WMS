<?php

declare(strict_types=1);

/**
 * Application Bootstrap
 *
 * Loaded by public/index.php and CLI entry points.
 * Registers the autoloader, loads .env, initialises the container,
 * and returns the configured Application instance.
 */

// ── Autoloader ────────────────────────────────────────────────────────────────
$autoloader = dirname(__DIR__) . '/vendor/autoload.php';
if (!file_exists($autoloader)) {
    http_response_code(503);
    exit('Dependencies not installed. Run: composer install');
}
require $autoloader;

// ── Load .env ─────────────────────────────────────────────────────────────────
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $key   = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");
            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        }
    }
}

// ── Helper: env() ─────────────────────────────────────────────────────────────
if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? getenv($key);
        if ($value === false) {
            return $default;
        }
        return match (strtolower((string)$value)) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'null', '(null)'   => null,
            'empty', '(empty)' => '',
            default            => $value,
        };
    }
}

// ── Error handling ────────────────────────────────────────────────────────────
$isDebug = env('APP_DEBUG', false);

if (!$isDebug) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(0);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

// ── Timezone (overridden per tenant after tenancy resolves) ───────────────────
date_default_timezone_set('UTC');

// ── Build and return the Application ──────────────────────────────────────────
use App\Core\Application;
use App\Core\Database;

$app = new Application(dirname(__DIR__));

// Ensure CLI entry points and seed/migration scripts can use the singleton DB
$app->make(Database::class);

return $app;
