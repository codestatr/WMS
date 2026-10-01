<?php

declare(strict_types=1);

namespace App\Services;

use App\Adapters\Payment\AdapterRegistry;
use App\Core\{Database, Logger};

/**
 * CronRunner — dispatches all background jobs.
 *
 * Each job has a minimum frequency (run at most once per N minutes).
 * The lock is stored in the `settings` table (key: cron_lock_{job}).
 *
 * To add a new job:
 *   1. Add an entry to self::JOBS with [description, frequency_minutes]
 *   2. Add a matching case to runJob()
 */
class CronRunner
{
    /** [job_name => [description, min_interval_minutes]] */
    private const JOBS = [
        'notifications'  => ['Flush notification queue (SMS/email/in-app)',      1],
        'webhooks'       => ['Deliver pending webhook events',                    1],
        'invoices'       => ['Auto-generate subscription invoices',              60],
        'dunning'        => ['Send overdue invoice reminders',                   60],
        'schedules'      => ['Generate collection schedules (next 7 days)',     360],
        'scoring'        => ['Compute collector performance scores',            1440],
        'iot_rollup'     => ['Aggregate IoT telemetry into hourly buckets',       60],
        'tax_invoices'   => ['Submit pending eTIMS tax invoice queue',            5],
        'permit_alerts'  => ['Send permit expiry reminder notifications',        720],
        'cleanup'        => ['Remove expired sessions, OTPs, stale locks',      720],
    ];

    public function __construct(
        private Database $db,
        private Logger   $logger,
        private string   $rootPath
    ) {}

    // ── Entry point ───────────────────────────────────────────────────────────

    public function run(string $job): void
    {
        $start = microtime(true);

        if ($job === 'all') {
            foreach (array_keys(self::JOBS) as $name) {
                $this->dispatch($name);
            }
        } elseif (isset(self::JOBS[$job])) {
            $this->dispatch($job);
        } else {
            $this->log('error', "Unknown job: {$job}");
            echo "Unknown job: {$job}\nAvailable: " . implode(', ', array_keys(self::JOBS)) . "\n";
            exit(1);
        }

        $elapsed = round(microtime(true) - $start, 2);
        $this->log('info', "CronRunner finished ({$elapsed}s)");
    }

    // ── Dispatch with frequency lock ──────────────────────────────────────────

    private function dispatch(string $job): void
    {
        [$description, $intervalMinutes] = self::JOBS[$job];

        if (!$this->acquireLock($job, $intervalMinutes)) {
            return; // Not due yet
        }

        $this->log('info', "Starting job: {$job} — {$description}");

        try {
            $this->runJob($job);
            $this->log('info', "Completed job: {$job}");
        } catch (\Throwable $e) {
            $this->log('error', "Job {$job} failed: " . $e->getMessage());
            $this->releaseLock($job); // Allow retry on next run
        }
    }

    // ── Job implementations ───────────────────────────────────────────────────

    private function runJob(string $job): void
    {
        match ($job) {
            'notifications' => $this->runNotifications(),
            'webhooks'      => $this->runWebhooks(),
            'invoices'      => $this->runInvoices(),
            'dunning'       => $this->runDunning(),
            'schedules'     => $this->runSchedules(),
            'scoring'       => $this->runScoring(),
            'iot_rollup'    => $this->runIotRollup(),
            'tax_invoices'  => $this->runTaxInvoices(),
            'permit_alerts' => $this->runPermitAlerts(),
            'cleanup'       => $this->runCleanup(),
            default         => throw new \InvalidArgumentException("No handler for job: {$job}"),
        };
    }

    private function runNotifications(): void
    {
        $tenants = $this->activeTenants();
        foreach ($tenants as $t) {
            $dispatcher = new NotificationDispatcher($this->db, (int)$t['id']);
            $result     = $dispatcher->processQueue(50);
            if ($result['sent'] > 0 || $result['failed'] > 0) {
                $this->log('info', "Notifications [{$t['id']}]: sent={$result['sent']} failed={$result['failed']}");
            }
        }
    }

    private function runWebhooks(): void
    {
        $tenants = $this->activeTenants();
        $svc     = new WebhookService($this->db);
        foreach ($tenants as $t) {
            $result = $svc->deliverPending((int)$t['id'], 100);
            if ($result['delivered'] > 0 || $result['failed'] > 0) {
                $this->log('info', "Webhooks [{$t['id']}]: delivered={$result['delivered']} failed={$result['failed']}");
            }
        }
    }

    private function runInvoices(): void
    {
        // Auto-generate subscription invoices where next_billing <= today
        $subs = $this->db->select(
            "SELECT s.*, sp.price_minor, sp.currency_code AS plan_currency,
                    t.invoice_prefix, t.invoice_next_seq, t.currency_code AS tenant_currency,
                    t.id AS tenant_id_col
             FROM subscriptions s
             JOIN service_plans sp ON sp.id = s.plan_id
             JOIN tenants t ON t.id = s.tenant_id
             WHERE s.status='active'
               AND s.next_billing <= CURDATE()
               AND s.deleted_at IS NULL",
            []
        );

        $generated = 0;
        foreach ($subs as $sub) {
            try {
                $tenantId    = (int)$sub['tenant_id'];
                $customerId  = (int)$sub['customer_id'];
                $amountMinor = (int)($sub['price_override_minor'] ?? $sub['price_minor']);
                $currency    = $sub['plan_currency'] ?? $sub['tenant_currency'] ?? 'KES';

                // Idempotency: skip if invoice already exists for this subscription + period
                $exists = $this->db->scalar(
                    "SELECT id FROM invoices
                     WHERE tenant_id=? AND subscription_id=? AND due_date=? AND deleted_at IS NULL LIMIT 1",
                    [$tenantId, $sub['id'], $sub['next_billing']]
                );
                if ($exists) continue;

                // Generate invoice number
                $seq = (int)$this->db->scalar(
                    "SELECT invoice_next_seq FROM tenants WHERE id=? LIMIT 1", [$tenantId]
                );
                $prefix = $sub['invoice_prefix'] ?? 'INV';
                $num    = $prefix . '-' . str_pad((string)$seq, 5, '0', STR_PAD_LEFT);

                $invoiceId = $this->db->insert(
                    "INSERT INTO invoices
                        (tenant_id, uuid, customer_id, subscription_id, invoice_number,
                         status, total_minor, paid_minor, currency_code,
                         issued_at, due_date, tax_invoice_status, created_at, updated_at)
                     VALUES (?,?,?,?,?,'sent',?,0,?,NOW(),?,  'not_required',NOW(),NOW())",
                    [
                        $tenantId, \App\Core\BaseModel::generateUuid(),
                        $customerId, $sub['id'], $num,
                        $amountMinor, $currency,
                        $sub['next_billing'],
                    ]
                );

                // Advance seq
                $this->db->statement(
                    "UPDATE tenants SET invoice_next_seq=invoice_next_seq+1 WHERE id=?", [$tenantId]
                );

                // Advance next_billing
                $nextBilling = $this->advanceBillingDate(
                    $sub['next_billing'],
                    $sub['billing_cycle'] ?? 'monthly'
                );
                $this->db->statement(
                    "UPDATE subscriptions SET next_billing=?, updated_at=NOW() WHERE id=?",
                    [$nextBilling, $sub['id']]
                );

                // Queue invoice notification
                $this->db->insert(
                    "INSERT INTO notification_queue
                        (tenant_id, channel, recipient, locale, subject, body, status,
                         reference_type, reference_id, created_at, updated_at)
                     VALUES (?,?,?,'en',?,?,'pending','invoice',?,NOW(),NOW())",
                    [$tenantId, 'sms',
                     $this->db->scalar("SELECT phone FROM customers WHERE id=? LIMIT 1", [$customerId]) ?? '',
                     'invoice.sent', json_encode(['invoice_id'=>$invoiceId]),
                     $invoiceId]
                );

                $generated++;
            } catch (\Throwable $e) {
                $this->log('error', "Invoice gen failed sub#{$sub['id']}: " . $e->getMessage());
            }
        }

        $this->log('info', "Invoices generated: {$generated}");
    }

    private function runDunning(): void
    {
        // [VERIFY] dunning day thresholds from tenant_settings
        $overdue = $this->db->select(
            "SELECT i.id, i.tenant_id, i.customer_id, i.invoice_number,
                    i.total_minor, i.currency_code, i.due_date,
                    DATEDIFF(CURDATE(), i.due_date) AS days_overdue,
                    c.phone, c.language
             FROM invoices i JOIN customers c ON c.id=i.customer_id
             WHERE i.status='overdue' AND i.deleted_at IS NULL
               AND DATEDIFF(CURDATE(), i.due_date) IN (
                   SELECT CAST(value AS UNSIGNED) FROM tenant_settings
                   WHERE tenant_id=i.tenant_id AND key IN ('dunning_day_1','dunning_day_2','dunning_day_3')
               )",
            []
        );

        $sent = 0;
        foreach ($overdue as $inv) {
            // Check not already dunned today
            $dunned = $this->db->scalar(
                "SELECT id FROM notification_queue
                 WHERE tenant_id=? AND reference_type='dunning' AND reference_id=?
                   AND DATE(created_at)=CURDATE() LIMIT 1",
                [$inv['tenant_id'], $inv['id']]
            );
            if ($dunned) continue;

            $this->db->insert(
                "INSERT INTO notification_queue
                    (tenant_id, channel, recipient, locale, subject, body, status,
                     reference_type, reference_id, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,'pending','dunning',?,NOW(),NOW())",
                [
                    $inv['tenant_id'], 'sms', $inv['phone'],
                    $inv['language'] ?? 'en',
                    'invoice.overdue',
                    json_encode([
                        'invoice_number' => $inv['invoice_number'],
                        'amount'         => format_money((int)$inv['total_minor'], $inv['currency_code']),
                        'days'           => $inv['days_overdue'],
                    ]),
                    $inv['id'],
                ]
            );
            $sent++;
        }

        $this->log('info', "Dunning notices queued: {$sent}");
    }

    private function runSchedules(): void
    {
        $tenants = $this->activeTenants();
        $svc     = new ScheduleService($this->db);
        $total   = 0;
        foreach ($tenants as $t) {
            try {
                $count = $svc->generateUpcoming((int)$t['id'], 7);
                $total += $count;
            } catch (\Throwable $e) {
                $this->log('error', "Schedule gen [{$t['id']}]: " . $e->getMessage());
            }
        }
        $this->log('info', "Schedules generated: {$total}");
    }

    private function runScoring(): void
    {
        $tenants = $this->activeTenants();
        foreach ($tenants as $t) {
            try {
                (new CollectorScoringService($this->db))->computeForTenant((int)$t['id']);
            } catch (\Throwable $e) {
                $this->log('error', "Scoring [{$t['id']}]: " . $e->getMessage());
            }
        }
        $this->log('info', 'Collector scores computed');
    }

    private function runIotRollup(): void
    {
        $tenants = $this->activeTenants();
        $svc     = new IoTService($this->db);
        $total   = 0;
        foreach ($tenants as $t) {
            $total += $svc->rollupHourly((int)$t['id']);
        }
        $this->log('info', "IoT roll-up: {$total} buckets");
    }

    private function runTaxInvoices(): void
    {
        $tenants = $this->activeTenants();
        $svc     = new TaxInvoiceService($this->db, $this->logger);
        foreach ($tenants as $t) {
            $result = $svc->processBatch((int)$t['id'], 20);
            if ($result['submitted'] > 0 || $result['failed'] > 0) {
                $this->log('info', "TaxInv [{$t['id']}]: submitted={$result['submitted']} failed={$result['failed']}");
            }
            $svc->pollPending((int)$t['id'], 50);
        }
    }

    private function runPermitAlerts(): void
    {
        // Alert when permit expiry is within reminder_days
        $expiring = $this->db->select(
            "SELECT p.*, t.id AS tenant_id_col
             FROM permits p JOIN tenants t ON t.id=p.tenant_id
             WHERE p.status='active'
               AND p.expiry_date = DATE_ADD(CURDATE(), INTERVAL p.reminder_days DAY)",
            []
        );

        foreach ($expiring as $permit) {
            // Check not already alerted today
            $alerted = $this->db->scalar(
                "SELECT id FROM notification_queue
                 WHERE tenant_id=? AND reference_type='permit_expiry' AND reference_id=?
                   AND DATE(created_at)=CURDATE() LIMIT 1",
                [$permit['tenant_id'], $permit['id']]
            );
            if ($alerted) continue;

            $adminEmail = $this->db->scalar(
                "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='admin_email' LIMIT 1",
                [$permit['tenant_id']]
            );
            if (!$adminEmail) continue;

            $this->db->insert(
                "INSERT INTO notification_queue
                    (tenant_id, channel, recipient, locale, subject, body, status,
                     reference_type, reference_id, created_at, updated_at)
                 VALUES (?,?,?,'en',?,?,'pending','permit_expiry',?,NOW(),NOW())",
                [
                    $permit['tenant_id'], 'email', $adminEmail,
                    'compliance.expiry',
                    json_encode([
                        'document_name' => $permit['permit_type'] . ' ' . $permit['permit_number'],
                        'expiry_date'   => $permit['expiry_date'],
                        'days'          => $permit['reminder_days'],
                        'name'          => $permit['holder_name'] ?? '',
                        'verify_note'   => '[VERIFY] permit renewal requirements with issuing authority',
                    ]),
                    $permit['id'],
                ]
            );
        }

        $this->log('info', 'Permit alerts queued: ' . count($expiring));
    }

    private function runCleanup(): void
    {
        // Expired sessions
        $s1 = $this->db->statement(
            "DELETE FROM sessions WHERE last_activity < ?", [time() - 86400 * 30]
        );
        // Used/expired portal OTPs
        $s2 = $this->db->statement(
            "DELETE FROM portal_otps WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );
        // Old cron lock keys
        $s3 = $this->db->statement(
            "DELETE FROM settings WHERE key LIKE 'cron_lock_%' AND updated_at < DATE_SUB(NOW(), INTERVAL 2 DAY)"
        );
        // Purge old audit logs beyond 2 years
        $s4 = $this->db->statement(
            "DELETE FROM audit_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 730 DAY)"
        );

        $this->log('info', "Cleanup: sessions, otps, old locks, old audit logs purged");
    }

    // ── Lock helpers ──────────────────────────────────────────────────────────

    private function acquireLock(string $job, int $intervalMinutes): bool
    {
        $key    = 'cron_lock_' . $job;
        $exists = $this->db->selectOne(
            "SELECT id, value, updated_at FROM settings WHERE key=? LIMIT 1", [$key]
        );

        if ($exists) {
            $lastRun = strtotime((string)($exists['updated_at'] ?? '1970-01-01'));
            if (time() - $lastRun < $intervalMinutes * 60) {
                return false; // Too soon
            }
            $this->db->statement(
                "UPDATE settings SET value=?, updated_at=NOW() WHERE key=?",
                [date('c'), $key]
            );
        } else {
            $this->db->statement(
                "INSERT INTO settings (key, value, updated_at) VALUES (?,?,NOW())
                 ON DUPLICATE KEY UPDATE value=VALUES(value), updated_at=NOW()",
                [$key, date('c')]
            );
        }

        return true;
    }

    private function releaseLock(string $job): void
    {
        $this->db->statement(
            "DELETE FROM settings WHERE key=?", ['cron_lock_' . $job]
        );
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function activeTenants(): array
    {
        return $this->db->select(
            "SELECT id, currency_code FROM tenants WHERE status='active' AND deleted_at IS NULL",
            []
        );
    }

    private function advanceBillingDate(string $date, string $cycle): string
    {
        return match ($cycle) {
            'weekly'    => date('Y-m-d', strtotime($date . ' +7 days')),
            'daily'     => date('Y-m-d', strtotime($date . ' +1 day')),
            'monthly'   => date('Y-m-d', strtotime($date . ' +1 month')),
            default     => date('Y-m-d', strtotime($date . ' +1 month')),
        };
    }

    private function log(string $level, string $message): void
    {
        $ts = date('Y-m-d H:i:s');
        $line = "[{$ts}] [{$level}] {$message}";
        echo $line . "\n";
        $this->logger->$level($message);
    }
}
