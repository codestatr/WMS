#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron: Send compliance and licence expiry reminder notifications.
 *
 * Checks:
 *  - compliance_instances expiring within the template's reminder_days window
 *    (stored as CSV: "90,60,30,7" — fires on each crossing day)
 *  - Queues email/SMS notifications via notification_queue
 *
 * Recommended schedule: daily at 02:30
 * crontab: 30 2 * * * php /var/www/wms/cron/compliance-reminders.php >> /var/www/wms/storage/logs/cron.log 2>&1
 */

require dirname(__DIR__) . '/cron/cron-base.php';

use App\Models\ComplianceInstanceModel;

cron_log('info', 'compliance-reminders starting');
cron_heartbeat('compliance_reminders');

// Refresh statuses for all tenants first
$tenants = $db->select("SELECT id, name FROM tenants WHERE status = 'active' AND deleted_at IS NULL", []);

$notificationsQueued = 0;
$errors              = [];

foreach ($tenants as $tenant) {
    $tenantId = (int) $tenant['id'];

    try {
        // Refresh computed status
        ComplianceInstanceModel::refreshStatuses($tenantId);

        // Fetch all instances expiring in the next 90 days
        $instances = $db->select(
            "SELECT ci.*, ct.name AS template_name, ct.reminder_days, ct.category,
                    ct.verify_note, ct.renewal_days
             FROM compliance_instances ci
             JOIN compliance_templates ct ON ct.id = ci.template_id
             WHERE ci.tenant_id = ?
               AND ci.status IN ('current','expiring_soon')
               AND ci.expiry_date IS NOT NULL
               AND ci.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)",
            [$tenantId]
        );

        foreach ($instances as $inst) {
            $daysLeft      = (int) (new \DateTime())->diff(new \DateTime($inst['expiry_date']))->days;
            $reminderDays  = array_map('intval', explode(',', $inst['reminder_days'] ?? '90,60,30,7'));

            // Fire reminder if today is within 1 day of a threshold
            $shouldNotify = false;
            foreach ($reminderDays as $threshold) {
                if (abs($daysLeft - $threshold) <= 1) {
                    $shouldNotify = true;
                    break;
                }
            }

            if (!$shouldNotify) continue;

            // Find tenant admin users to notify
            $admins = $db->select(
                "SELECT u.id, u.email, u.phone, u.preferred_locale
                 FROM users u
                 JOIN roles r ON r.id = u.role_id
                 WHERE u.tenant_id = ? AND r.slug IN ('super_admin','manager')
                   AND u.status = 'active' AND u.deleted_at IS NULL
                 LIMIT 5",
                [$tenantId]
            );

            foreach ($admins as $admin) {
                $locale  = $admin['preferred_locale'] ?? 'en';
                $subject = "Compliance Expiry: {$inst['template_name']} expires in {$daysLeft} days";
                $body    = "REMINDER: {$inst['template_name']} (Category: {$inst['category']}) "
                         . "expires on {$inst['expiry_date']} ({$daysLeft} days remaining).\n"
                         . ($inst['verify_note'] ? "\n⚠ Note: {$inst['verify_note']}" : '')
                         . "\nLicence number: " . ($inst['licence_number'] ?? 'N/A')
                         . "\nAction required before expiry.";

                // Queue email notification
                if ($admin['email']) {
                    $db->insert(
                        "INSERT INTO notification_queue
                            (tenant_id, channel, recipient, locale, subject, body,
                             status, reference_type, reference_id, created_at, updated_at)
                         VALUES (?, 'email', ?, ?, ?, ?, 'pending', 'compliance_instance', ?, NOW(), NOW())",
                        [$tenantId, $admin['email'], $locale, $subject, $body, $inst['id']]
                    );
                    $notificationsQueued++;
                }
            }
        }

        cron_log('info', "Tenant {$tenant['name']}: checked " . count($instances) . " instances.");

    } catch (\Throwable $e) {
        $errors[] = "Tenant {$tenant['name']}: " . $e->getMessage();
        cron_log('error', "Tenant {$tenant['name']} failed: " . $e->getMessage());
    }
}

cron_log('info', 'compliance-reminders complete', [
    'notifications_queued' => $notificationsQueued,
    'errors'               => count($errors),
]);

exit(empty($errors) ? 0 : 1);
