#!/usr/bin/env php
<?php

/**
 * WMS Cron Runner — CLI entry point.
 *
 * Usage (add to crontab, run every minute):
 *   * * * * * php /var/www/html/bin/cron.php >> /var/log/wms-cron.log 2>&1
 *
 * Or run a specific job:
 *   php bin/cron.php notifications
 *   php bin/cron.php webhooks
 *   php bin/cron.php invoices
 *   php bin/cron.php scoring
 *   php bin/cron.php iot_rollup
 *   php bin/cron.php tax_invoices
 *   php bin/cron.php permit_alerts
 *   php bin/cron.php dunning
 *   php bin/cron.php schedules
 *   php bin/cron.php all          ← runs everything in order
 *
 * Each job is frequency-guarded via a last_run lock in the `settings` table
 * so running this every minute is safe — most jobs only execute when due.
 */

declare(strict_types=1);

// ── Bootstrap ─────────────────────────────────────────────────────────────────

define('CRON_MODE', true);

$root = dirname(__DIR__);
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

// Boot application just enough for DB + services (no HTTP)
$app = require_once $root . '/bootstrap/app.php';

use App\Core\{Database, Logger};
use App\Services\{
    CronRunner,
    NotificationDispatcher,
    PayoutService,
    ScheduleService,
    CollectorScoringService,
    TaxInvoiceService,
    WebhookService,
    IoTService,
    SecretsService,
};
use App\Adapters\Payment\AdapterRegistry;

$db     = Database::getInstance();
$logger = Logger::getInstance();

// ── CronRunner ────────────────────────────────────────────────────────────────

$runner = new CronRunner($db, $logger, $root);
$job    = $argv[1] ?? 'all';

$runner->run($job);
