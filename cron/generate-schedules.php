#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron: Generate rolling 30-day collection schedules for all tenants.
 *
 * Recommended schedule: daily at 02:00
 * crontab: 0 2 * * * php /var/www/wms/cron/generate-schedules.php >> /var/www/wms/storage/logs/cron.log 2>&1
 *
 * Options:
 *   --tenant=N        Only process a specific tenant ID
 *   --days=N          Generate N days ahead (default 30, max 90)
 *   --from=YYYY-MM-DD Start date (default today)
 *   --dry-run         Report what would be created without inserting
 */

require dirname(__DIR__) . '/cron/cron-base.php';

use App\Core\Database;
use App\Services\ScheduleService;

$args = array_slice($argv, 1);

$specificTenantId = null;
$days             = 30;
$from             = '';
$dryRun           = in_array('--dry-run', $args);

foreach ($args as $arg) {
    if (str_starts_with($arg, '--tenant='))  $specificTenantId = (int) substr($arg, 9);
    if (str_starts_with($arg, '--days='))    $days = min(90, max(7, (int) substr($arg, 7)));
    if (str_starts_with($arg, '--from='))    $from = substr($arg, 7);
}

cron_log('info', 'generate-schedules starting', [
    'tenant' => $specificTenantId ?? 'all',
    'days'   => $days,
    'from'   => $from ?: 'today',
    'dry_run'=> $dryRun,
]);

cron_heartbeat('generate_schedules');

// Load tenants to process
$tenantQuery  = $specificTenantId
    ? "SELECT id, name FROM tenants WHERE id = ? AND status = 'active' AND deleted_at IS NULL"
    : "SELECT id, name FROM tenants WHERE status = 'active' AND deleted_at IS NULL ORDER BY id";
$tenantParams = $specificTenantId ? [$specificTenantId] : [];
$tenants      = $db->select($tenantQuery, $tenantParams);

if (empty($tenants)) {
    cron_log('warning', 'No active tenants found.');
    exit(0);
}

$service      = new ScheduleService($db);
$totalCreated = 0;
$totalSkipped = 0;
$errors       = [];

foreach ($tenants as $tenant) {
    $tenantId = (int) $tenant['id'];

    try {
        if ($dryRun) {
            // Count routes only
            $routeCount = (int) $db->scalar(
                "SELECT COUNT(*) FROM routes WHERE tenant_id = ? AND is_active = 1 AND deleted_at IS NULL",
                [$tenantId]
            );
            cron_log('info', "[DRY-RUN] Tenant {$tenant['name']} has {$routeCount} active routes.");
            continue;
        }

        $result = $service->generateForTenant($tenantId, $from, $days);
        $totalCreated += $result['created'];
        $totalSkipped += $result['skipped'];

        cron_log('info', "Tenant {$tenant['name']}: created={$result['created']}, skipped={$result['skipped']}");

    } catch (\Throwable $e) {
        $errors[] = "Tenant {$tenant['name']}: " . $e->getMessage();
        cron_log('error', "Tenant {$tenant['name']} failed: " . $e->getMessage());
    }
}

cron_log('info', "generate-schedules complete", [
    'total_created' => $totalCreated,
    'total_skipped' => $totalSkipped,
    'errors'        => count($errors),
]);

if (!empty($errors)) {
    foreach ($errors as $err) {
        cron_log('error', $err);
    }
    exit(1);
}

exit(0);
