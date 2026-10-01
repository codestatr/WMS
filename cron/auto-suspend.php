#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron: Auto-suspend customer accounts past grace period.
 *
 * Suspends subscriptions (not the customer account) where:
 *  - Status is 'active'
 *  - An invoice is overdue by more than (due_date + grace_days) days
 *
 * crontab: 45 2 * * * php /var/www/wms/cron/auto-suspend.php >> /var/www/wms/storage/logs/cron.log 2>&1
 */

require dirname(__DIR__) . '/cron/cron-base.php';

cron_log('info', 'auto-suspend starting');
cron_heartbeat('auto_suspend');

$tenants    = $db->select("SELECT id, name FROM tenants WHERE status = 'active' AND deleted_at IS NULL", []);
$suspended  = 0;

foreach ($tenants as $tenant) {
    $tenantId = (int) $tenant['id'];

    try {
        // Find subscriptions where the customer has invoices overdue beyond grace
        $candidates = $db->select(
            "SELECT DISTINCT s.id AS sub_id, s.customer_id, s.grace_days,
                    i.invoice_number, i.due_date, i.total_minor, i.paid_minor
             FROM subscriptions s
             JOIN invoices i ON i.customer_id = s.customer_id
                             AND i.tenant_id  = s.tenant_id
             WHERE s.tenant_id = ? AND s.status = 'active' AND s.deleted_at IS NULL
               AND i.status IN ('sent','partially_paid','overdue')
               AND i.due_date < DATE_SUB(CURDATE(), INTERVAL s.grace_days DAY)
               AND i.deleted_at IS NULL",
            [$tenantId]
        );

        foreach ($candidates as $c) {
            $db->statement(
                "UPDATE subscriptions SET status = 'paused', updated_at = NOW()
                 WHERE id = ? AND tenant_id = ? AND status = 'active'",
                [$c['sub_id'], $tenantId]
            );

            // Queue notification
            $customer = $db->selectOne("SELECT name, email, phone, language FROM customers WHERE id = ? LIMIT 1", [$c['customer_id']]);
            if ($customer) {
                $locale  = $customer['language'] ?? 'en';
                $subject = 'Your WMS service has been paused due to an overdue invoice';
                $body    = "Dear {$customer['name']},\n\n"
                         . "Your waste collection service has been paused because invoice {$c['invoice_number']} "
                         . "is overdue by more than {$c['grace_days']} days.\n\n"
                         . "Please pay the outstanding balance to resume your service.\n\n"
                         . "Contact support if you need assistance.";

                foreach (['email', 'phone'] as $ch) {
                    $recipient = $customer[$ch === 'email' ? 'email' : 'phone'] ?? '';
                    if (!$recipient) continue;
                    $db->insert(
                        "INSERT INTO notification_queue
                            (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,'pending','subscription',?,NOW(),NOW())",
                        [$tenantId, $ch === 'email' ? 'email' : 'sms', $recipient, $locale, $subject, $body, $c['sub_id']]
                    );
                }
            }

            $suspended++;
        }

        if ($suspended > 0) {
            cron_log('info', "Tenant {$tenant['name']}: suspended subscriptions={$suspended}");
        }

    } catch (\Throwable $e) {
        cron_log('error', "Tenant {$tenant['name']} auto-suspend failed: " . $e->getMessage());
    }
}

cron_log('info', "auto-suspend complete: suspended={$suspended}");
exit(0);
