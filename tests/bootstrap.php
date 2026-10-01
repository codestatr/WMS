<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap — loads autoloader and sets up testing environment.
 * Uses an in-memory SQLite database when DB_NAME=':memory:' is set,
 * or connects to a real wms_test MySQL database otherwise.
 */

define('ROOT', dirname(__DIR__));
define('TESTING', true);

// Load env from phpunit.xml php vars (already in $_ENV via phpunit)
foreach ($_ENV as $k => $v) {
    putenv("{$k}={$v}");
}

require_once ROOT . '/vendor/autoload.php';

// Minimal bootstrap without HTTP routing
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';

// Helper functions needed by tests
if (!function_exists('base_path')) {
    function base_path(string $path = ''): string {
        return ROOT . ($path ? '/' . ltrim($path, '/') : '');
    }
}
if (!function_exists('storage_path')) {
    function storage_path(string $path = ''): string {
        return ROOT . '/storage' . ($path ? '/' . ltrim($path, '/') : '');
    }
}
if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed {
        return $_ENV[$key] ?? getenv($key) ?: $default;
    }
}
if (!function_exists('format_money')) {
    function format_money(int $minor, string $currency = 'KES'): string {
        return $currency . ' ' . number_format($minor / 100, 2);
    }
}
if (!function_exists('e')) {
    function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('te')) {
    function te(string $key, array $params = []): string { return $key; }
}
if (!function_exists('t')) {
    function t(string $domain, string $key, array $params = []): string { return $key; }
}
if (!function_exists('csrf_field')) {
    function csrf_field(): string { return ''; }
}
