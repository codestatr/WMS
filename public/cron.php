<?php

/**
 * HTTP-triggered cron endpoint (for platforms that don't allow CLI cron, e.g. shared hosting).
 *
 * SECURITY: Protect with a secret token. Set CRON_SECRET in .env.
 * Call with: GET /cron.php?secret=YOUR_SECRET&job=all
 *
 * Do NOT expose this endpoint publicly without a secret.
 * Prefer the CLI runner (bin/cron.php) for production environments.
 *
 * [VERIFY] your hosting provider's preferred cron setup.
 */

declare(strict_types=1);

// Load the project environment before checking the secret.
$root = dirname(__DIR__);
if (file_exists($root . '/.env')) {
    foreach (file($root . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        if (!array_key_exists(trim($key), $_ENV)) {
            $_ENV[trim($key)] = trim($value, " \t\n\r\0\x0B\"'");
        }
    }
}

// ── Secret guard ──────────────────────────────────────────────────────────────
$secret = $_ENV['CRON_SECRET'] ?? (getenv('CRON_SECRET') ?: '');
$provided = $_GET['secret'] ?? $_SERVER['HTTP_X_CRON_SECRET'] ?? '';

if (!$secret || !hash_equals($secret, $provided)) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    exit;
}

// ── Bootstrap ─────────────────────────────────────────────────────────────────
if (!file_exists($root . '/vendor/autoload.php')) {
    http_response_code(500);
    echo json_encode(['error' => 'autoload_missing']);
    exit;
}

require_once $root . '/vendor/autoload.php';

// Load .env
if (file_exists($root . '/.env')) {
    $lines = file($root . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($value, '"\'');
        putenv(trim($key) . '=' . trim($value, '"\''));
    }
}

require_once $root . '/bootstrap/app.php';

use App\Core\{Database, Logger};
use App\Services\CronRunner;

header('Content-Type: application/json');

$db     = Database::getInstance();
$logger = Logger::getInstance();
$runner = new CronRunner($db, $logger, $root);
$job    = preg_replace('/[^a-z_]/', '', (string)($_GET['job'] ?? 'all'));

// Capture output
ob_start();
try {
    $runner->run($job);
    $output  = ob_get_clean();
    $success = true;
} catch (\Throwable $e) {
    $output  = ob_get_clean();
    $success = false;
    $output .= "\nError: " . $e->getMessage();
}

echo json_encode([
    'success' => $success,
    'job'     => $job,
    'output'  => $output,
    'time'    => date('c'),
]);
