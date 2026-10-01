#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron: Auto-generate invoices for subscriptions due today.
 *
 * crontab: 5 2 * * * php /var/www/wms/cron/generate-invoices.php >> /var/www/wms/storage/logs/cron.log 2>&1
 */

require dirname(__DIR__) . '/cron/cron-base.php';

use App\Services\InvoiceService;

cron_log('info', 'generate-invoices starting');
cron_heartbeat('generate_invoices');

$tenants = $db->select("SELECT id, name FROM tenants WHERE status = 'active' AND deleted_at IS NULL", []);
$service = new InvoiceService($db);
$totalCreated = 0;

foreach ($tenants as $tenant) {
    try {
        $result = $service->generateDue((int) $tenant['id']);
        $totalCreated += $result['created'];
        if ($result['created'] > 0) {
            cron_log('info', "Tenant {$tenant['name']}: created={$result['created']} skipped={$result['skipped']}");
        }
    } catch (\Throwable $e) {
        cron_log('error', "Tenant {$tenant['name']} failed: " . $e->getMessage());
    }
}

cron_log('info', "generate-invoices complete: total_created={$totalCreated}");
exit(0);
