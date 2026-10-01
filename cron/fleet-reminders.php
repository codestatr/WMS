#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron: Fleet expiry reminders — vehicles and drivers.
 *
 * Checks (configurable window defaults to 30 days):
 *  - Vehicle insurance expiry
 *  - Vehicle inspection expiry
 *  - Driver licence expiry
 *  - Driver safety record expiry (medical, training, PPE)
 *
 * Queues email and SMS notifications via notification_queue.
 *
 * Recommended schedule: daily at 02:35
 * crontab: 35 2 * * * php /var/www/wms/cron/fleet-reminders.php >> /var/www/wms/storage/logs/cron.log 2>&1
 *
 * Options:
 *   --days=N   Alert window in days ahead (default 30)
 */

require dirname(__DIR__) . '/cron/cron-base.php';

use App\Models\{DriverModel, VehicleModel};

$args = array_slice($argv, 1);
$days = 30;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--days=')) $days = max(7, min(90, (int) substr($arg, 7)));
}

cron_log('info', 'fleet-reminders starting', ['days' => $days]);
cron_heartbeat('fleet_reminders');

$tenants             = $db->select("SELECT id, name, currency_code FROM tenants WHERE status = 'active' AND deleted_at IS NULL", []);
$notificationsQueued = 0;
$errors              = [];

foreach ($tenants as $tenant) {
    $tenantId = (int) $tenant['id'];

    try {
        // ── Vehicle expiry alerts ─────────────────────────────────────────────
        $expiringVehicles = VehicleModel::expiringSoon($tenantId, $days);

        foreach ($expiringVehicles as $v) {
            $alertType = ucfirst($v['alert_type'] ?? 'unknown');
            $expDate   = substr($v['alert_date'] ?? '', 0, 10);
            $daysLeft  = $v['alert_date']
                ? max(0, (int) (new \DateTime())->diff(new \DateTime($v['alert_date']))->days)
                : 0;

            $subject = "Vehicle Alert: {$v['registration']} — {$alertType} expires in {$daysLeft} days";
            $body    = "{$alertType} for vehicle {$v['registration']} expires on {$expDate} ({$daysLeft} days).\n"
                     . "Please renew before the expiry date to remain compliant.";

            $this->queueAdminNotification($db, $tenantId, $subject, $body, 'vehicle', $v['id'], $notificationsQueued);
        }

        // ── Driver licence alerts ─────────────────────────────────────────────
        $expiringLicences = DriverModel::expiringLicences($tenantId, $days);

        foreach ($expiringLicences as $d) {
            $expDate  = substr($d['licence_expiry'] ?? '', 0, 10);
            $daysLeft = $d['licence_expiry']
                ? max(0, (int) (new \DateTime())->diff(new \DateTime($d['licence_expiry']))->days)
                : 0;

            $subject = "Driver Alert: {$d['name']} — Licence expires in {$daysLeft} days";
            $body    = "Driver licence for {$d['name']} (#{$d['licence_number']}) expires on {$expDate} ({$daysLeft} days).\n"
                     . "Ensure renewal before expiry to remain operational.";

            queueAdminNotification($db, $tenantId, $subject, $body, 'driver', $d['id'], $notificationsQueued);
        }

        // ── Driver safety record expiry ───────────────────────────────────────
        $expiringSafety = DriverModel::expiringSafetyRecords($tenantId, $days);

        foreach ($expiringSafety as $s) {
            $type     = ucwords(str_replace('_', ' ', $s['type'] ?? ''));
            $expDate  = substr($s['expires_at'] ?? '', 0, 10);
            $daysLeft = $s['expires_at']
                ? max(0, (int) (new \DateTime())->diff(new \DateTime($s['expires_at']))->days)
                : 0;

            $subject = "Safety Record: {$s['driver_name']} — {$type} expires in {$daysLeft} days";
            $body    = "{$type} record for driver {$s['driver_name']} expires on {$expDate} ({$daysLeft} days).\n"
                     . "Description: {$s['description']}";

            queueAdminNotification($db, $tenantId, $subject, $body, 'driver', $s['driver_id'], $notificationsQueued);
        }

        cron_log('info', "Tenant {$tenant['name']}: vehicles=" . count($expiringVehicles)
            . " licences=" . count($expiringLicences)
            . " safety=" . count($expiringSafety));

    } catch (\Throwable $e) {
        $errors[] = "Tenant {$tenant['name']}: " . $e->getMessage();
        cron_log('error', "Tenant {$tenant['name']} failed: " . $e->getMessage());
    }
}

cron_log('info', 'fleet-reminders complete', [
    'notifications_queued' => $notificationsQueued,
    'errors'               => count($errors),
]);

exit(empty($errors) ? 0 : 1);

// ── Helper ────────────────────────────────────────────────────────────────────

/**
 * Queue email notifications for all admin/manager users of a tenant.
 */
function queueAdminNotification(
    \App\Core\Database $db,
    int    $tenantId,
    string $subject,
    string $body,
    string $refType,
    int    $refId,
    int    &$count
): void {
    $admins = $db->select(
        "SELECT u.id, u.email, u.phone, u.preferred_locale
         FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE u.tenant_id = ? AND r.slug IN ('super_admin','manager','dispatcher')
           AND u.status = 'active' AND u.deleted_at IS NULL
         LIMIT 5",
        [$tenantId]
    );

    foreach ($admins as $admin) {
        if (!$admin['email']) continue;

        $db->insert(
            "INSERT INTO notification_queue
                (tenant_id, channel, recipient, locale, subject, body,
                 status, reference_type, reference_id, created_at, updated_at)
             VALUES (?, 'email', ?, ?, ?, ?, 'pending', ?, ?, NOW(), NOW())",
            [
                $tenantId,
                $admin['email'],
                $admin['preferred_locale'] ?? 'en',
                $subject,
                $body,
                $refType,
                $refId,
            ]
        );
        $count++;
    }
}
