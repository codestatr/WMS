#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron: Dunning — email/SMS reminders for overdue invoices.
 *
 * Reminder schedule (configurable per tenant via tenant_settings.dunning_days):
 *   Day 1  after due: first reminder
 *   Day 7  after due: second reminder
 *   Day 14 after due: final reminder + suspension warning
 *
 * crontab: 10 2 * * * php /var/www/wms/cron/dunning.php >> /var/www/wms/storage/logs/cron.log 2>&1
 */

require dirname(__DIR__) . '/cron/cron-base.php';

use App\Models\InvoiceModel;

cron_log('info', 'dunning starting');
cron_heartbeat('dunning');

$tenants   = $db->select("SELECT id, name, currency_code FROM tenants WHERE status = 'active' AND deleted_at IS NULL", []);
$queued    = 0;
$today     = new DateTime();

foreach ($tenants as $tenant) {
    $tenantId = (int) $tenant['id'];

    try {
        // Dunning days: configurable, default 1,7,14
        $dunningDaysCsv = $db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'dunning_days' LIMIT 1",
            [$tenantId]
        ) ?? '1,7,14';
        $dunningDays = array_map('intval', explode(',', $dunningDaysCsv));

        $overdue = InvoiceModel::overdue($tenantId);

        foreach ($overdue as $inv) {
            $dueDate  = new DateTime($inv['due_date']);
            $daysLate = (int) $today->diff($dueDate)->days;

            if (!in_array($daysLate, $dunningDays)) continue;

            $locale  = $inv['language'] ?? 'en';
            $amount  = format_money((int)$inv['total_minor'] - (int)$inv['paid_minor'], $inv['currency_code'] ?? $tenant['currency_code']);
            $isFinal = $daysLate >= max($dunningDays);

            $subject = $isFinal
                ? "Final reminder: Invoice {$inv['invoice_number']} is {$daysLate} days overdue"
                : "Reminder: Invoice {$inv['invoice_number']} is overdue — {$amount} outstanding";

            $body = "Dear {$inv['customer_name']},\n\n"
                  . "Invoice {$inv['invoice_number']} for {$amount} was due on {$inv['due_date']} and is now {$daysLate} day(s) overdue.\n\n"
                  . "Please settle this invoice to avoid service interruption.\n\n"
                  . ($isFinal ? "WARNING: Your service may be suspended if payment is not received within 7 days.\n\n" : '')
                  . "If you have already paid, please ignore this notice or contact support with your receipt.";

            // Queue email
            if (!empty($inv['email'])) {
                $db->insert(
                    "INSERT INTO notification_queue
                        (tenant_id, channel, recipient, locale, subject, body,
                         status, reference_type, reference_id, created_at, updated_at)
                     VALUES (?,?,?,?,?,?,'pending','invoice',?,NOW(),NOW())",
                    [$tenantId, 'email', $inv['email'], $locale, $subject, $body, $inv['id']]
                );
                $queued++;
            }

            // Queue SMS (short version)
            if (!empty($inv['phone'])) {
                $smsBody = "WMS: Invoice {$inv['invoice_number']} — {$amount} overdue {$daysLate}d."
                    . ($isFinal ? ' Suspension warning.' : ' Please pay.');
                $db->insert(
                    "INSERT INTO notification_queue
                        (tenant_id, channel, recipient, locale, subject, body,
                         status, reference_type, reference_id, created_at, updated_at)
                     VALUES (?,?,?,?,?,?,'pending','invoice',?,NOW(),NOW())",
                    [$tenantId, 'sms', $inv['phone'], $locale, '', $smsBody, $inv['id']]
                );
                $queued++;
            }
        }

        if (!empty($overdue)) {
            cron_log('info', "Tenant {$tenant['name']}: overdue=" . count($overdue) . " queued={$queued}");
        }

    } catch (\Throwable $e) {
        cron_log('error', "Tenant {$tenant['name']} dunning failed: " . $e->getMessage());
    }
}

cron_log('info', "dunning complete: queued={$queued}");
exit(0);
