<?php

declare(strict_types=1);

/**
 * Base include for all cron scripts.
 * Bootstraps the application and provides helper functions.
 */

$app    = require dirname(__DIR__) . '/bootstrap/app.php';
$logger = $app->make(\App\Core\Logger::class);
$db     = $app->make(\App\Core\Database::class);

/**
 * Log a cron message to stdout (captured by crontab >> log redirect).
 */
function cron_log(string $level, string $message, array $context = []): void
{
    global $logger;
    $logger->$level("[CRON] {$message}", $context);
    $ts  = date('Y-m-d H:i:s');
    $ctx = empty($context) ? '' : ' ' . json_encode($context, JSON_UNESCAPED_UNICODE);
    echo "[{$ts}] [{$level}] {$message}{$ctx}\n";
}

/**
 * Record that this cron job ran (updates settings table for health page).
 */
function cron_heartbeat(string $jobName): void
{
    global $db;
    try {
        $db->statement(
            "INSERT INTO settings (`group`, `key`, `value`) VALUES ('cron_last_run', ?, NOW())
             ON DUPLICATE KEY UPDATE `value` = NOW(), updated_at = NOW()",
            [$jobName]
        );
    } catch (\Throwable) {}
}
