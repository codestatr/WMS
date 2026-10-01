#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron: Verify wallet balances equal the sum of their ledger entries.
 * Alerts on any mismatch (nightly integrity check).
 *
 * crontab: 20 2 * * * php /var/www/wms/cron/wallet-integrity.php >> /var/www/wms/storage/logs/cron.log 2>&1
 */

require dirname(__DIR__) . '/cron/cron-base.php';

use App\Services\WalletLedger;

cron_log('info', 'wallet-integrity starting');
cron_heartbeat('wallet_integrity');

$tenants    = $db->select("SELECT id, name FROM tenants WHERE status = 'active' AND deleted_at IS NULL", []);
$mismatches = 0;

foreach ($tenants as $tenant) {
    $tenantId = (int) $tenant['id'];

    try {
        $ledger = new WalletLedger($db);
        $bad    = $ledger->verifyIntegrity($tenantId);

        if (!empty($bad)) {
            $mismatches += count($bad);
            cron_log('error', "WALLET INTEGRITY MISMATCH — Tenant {$tenant['name']}: wallet_ids=" . implode(',', $bad));

            // Queue alert to all super admins
            $admins = $db->select(
                "SELECT u.email FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.tenant_id = ? AND r.slug IN ('super_admin','manager')
                   AND u.status = 'active' AND u.deleted_at IS NULL LIMIT 5",
                [$tenantId]
            );

            foreach ($admins as $admin) {
                $db->insert(
                    "INSERT INTO notification_queue
                        (tenant_id, channel, recipient, locale, subject, body,
                         status, reference_type, reference_id, created_at, updated_at)
                     VALUES (?,?,?,'en',?,?,'pending','wallet',0,NOW(),NOW())",
                    [
                        $tenantId,
                        'email',
                        $admin['email'],
                        'ALERT: Wallet integrity mismatch detected',
                        "CRITICAL: Wallet balance mismatch detected for tenant {$tenant['name']}.\n"
                            . "Wallet IDs with mismatches: " . implode(', ', $bad) . "\n\n"
                            . "Investigate immediately. The ledger may contain corrupt or missing entries.",
                    ]
                );
            }
        }

    } catch (\Throwable $e) {
        cron_log('error', "Tenant {$tenant['name']} wallet-integrity failed: " . $e->getMessage());
    }
}

$status = $mismatches > 0 ? 1 : 0;
cron_log($mismatches > 0 ? 'error' : 'info', "wallet-integrity complete: mismatches={$mismatches}");
exit($status);
