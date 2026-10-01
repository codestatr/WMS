#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/cron-base.php';

cron_log('info', 'generate-platform-invoices starting');
cron_heartbeat('generate_platform_invoices');

$subscriptions = $db->select("SELECT * FROM platform_subscriptions WHERE is_active=1 AND amount_minor>0 AND next_invoice_date<=CURDATE()");
$created = 0;
foreach ($subscriptions as $sub) {
    $next = $sub['next_invoice_date'];
    while ($next <= date('Y-m-d')) {
        $periodEnd = date('Y-m-t', strtotime($next));
        $created += $db->statement(
            "INSERT IGNORE INTO platform_invoices (tenant_id,period_start,period_end,due_date,amount_minor,currency_code,status,created_at) VALUES (?,?,?,?,?,?,'unpaid',NOW())",
            [$sub['tenant_id'],$next,$periodEnd,$next,$sub['amount_minor'],$sub['currency_code']]
        );
        $next = date('Y-m-01', strtotime($next . ' first day of next month'));
    }
    $db->statement('UPDATE platform_subscriptions SET next_invoice_date=?,updated_at=NOW() WHERE id=?',[$next,$sub['id']]);
}

cron_log('info', 'generate-platform-invoices complete', ['created' => $created]);
exit(0);
