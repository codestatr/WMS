<?php

declare(strict_types=1);

namespace App\Services;

use App\Adapters\TaxInvoice\{KraTimsAdapter, TaxInvoiceInterface};
use App\Core\{Database, Logger};

/**
 * TaxInvoiceService — tax_invoice_queue processor.
 *
 * Queue lifecycle:
 *   pending  → processing → submitted (provider_ref set, qr stored)
 *                        → failed    (error stored, retry_count++)
 *   submitted → accepted  (confirmed by poll)
 *             → rejected  (terminal)
 *
 * Designed to be called from a cron job (Phase 14) or an admin "Process Now" button.
 * Max retries: 3 (configurable per tenant via tenant_settings.tax_invoice_max_retries).
 * Retry back-off: exponential — 5 min, 30 min, 2 hr.
 *
 * [VERIFY] field mappings in buildInvoicePayload() against your KRA eTIMS spec.
 */
class TaxInvoiceService
{
    private const DEFAULT_MAX_RETRIES = 3;
    private const BACKOFF_MINUTES     = [5, 30, 120];

    public function __construct(
        private Database $db,
        private Logger   $logger
    ) {}

    // ── Queue processing ──────────────────────────────────────────────────────

    /**
     * Process up to $batchSize pending rows for a tenant.
     * Call this from cron every 5 minutes.
     *
     * @return array{submitted: int, failed: int, skipped: int}
     */
    public function processBatch(int $tenantId, int $batchSize = 20): array
    {
        $adapter = $this->resolveAdapter($tenantId);
        if (!$adapter) {
            return ['submitted' => 0, 'failed' => 0, 'skipped' => 0, 'reason' => 'adapter_not_configured'];
        }

        $maxRetries = (int)($this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='tax_invoice_max_retries' LIMIT 1",
            [$tenantId]
        ) ?? self::DEFAULT_MAX_RETRIES);

        $rows = $this->db->select(
            "SELECT * FROM tax_invoice_queue
             WHERE tenant_id=? AND status IN ('pending','failed')
               AND retry_count < ?
               AND (next_retry_at IS NULL OR next_retry_at <= NOW())
             ORDER BY created_at ASC LIMIT ?",
            [$tenantId, $maxRetries, $batchSize]
        );

        $submitted = 0;
        $failed    = 0;
        $skipped   = 0;

        foreach ($rows as $row) {
            try {
                $result = $this->processRow($row, $adapter, $tenantId);
                if ($result) $submitted++;
                else         $failed++;
            } catch (\Throwable $e) {
                $failed++;
                $this->logger->error('TaxInvoiceService: unexpected error', [
                    'queue_id' => $row['id'],
                    'error'    => $e->getMessage(),
                ]);
            }
        }

        return ['submitted' => $submitted, 'failed' => $failed, 'skipped' => $skipped];
    }

    /**
     * Process a single queue row.
     * Returns true on success, false on failure.
     */
    public function processRow(array $row, TaxInvoiceInterface $adapter, int $tenantId): bool
    {
        // Lock the row
        $this->db->statement(
            "UPDATE tax_invoice_queue SET status='processing', updated_at=NOW() WHERE id=? AND status != 'submitted'",
            [$row['id']]
        );

        // Build payload from the linked invoice
        $invoice = $this->db->selectOne(
            "SELECT i.*, c.name AS customer_name, c.tax_id AS customer_pin
             FROM invoices i
             LEFT JOIN customers c ON c.id = i.customer_id
             WHERE i.id=? AND i.tenant_id=? LIMIT 1",
            [$row['invoice_id'], $tenantId]
        );

        if (!$invoice) {
            $this->markFailed($row['id'], $tenantId, 'Invoice not found', $row['retry_count']);
            return false;
        }

        $items = $this->db->select(
            "SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY id ASC",
            [$invoice['id']]
        );

        $payload = $this->buildInvoicePayload($invoice, $items);

        $result = $adapter->submit($payload);

        if ($result['success']) {
            $this->markSubmitted($row['id'], $tenantId, $result);

            // Write QR and eTIMS ref back to the invoice
            $this->db->statement(
                "UPDATE invoices
                 SET tax_invoice_ref=?, tax_invoice_qr=?, tax_invoice_status='submitted',
                     tax_invoice_signed_at=?, updated_at=NOW()
                 WHERE id=?",
                [
                    $result['provider_ref'],
                    $result['qr_code_data'],
                    $result['signed_at'],
                    $invoice['id'],
                ]
            );

            $this->logger->info('TaxInvoiceService: submitted', [
                'queue_id'    => $row['id'],
                'invoice_id'  => $invoice['id'],
                'provider_ref'=> $result['provider_ref'],
            ]);
            return true;
        }

        $this->markFailed($row['id'], $tenantId, $result['error'] ?? 'Unknown error', $row['retry_count']);
        return false;
    }

    /**
     * Poll accepted/submitted rows to confirm final status.
     */
    public function pollPending(int $tenantId, int $batchSize = 50): array
    {
        $adapter = $this->resolveAdapter($tenantId);
        if (!$adapter) return ['confirmed' => 0, 'rejected' => 0];

        $rows = $this->db->select(
            "SELECT * FROM tax_invoice_queue WHERE tenant_id=? AND status='submitted'
             AND provider_ref IS NOT NULL ORDER BY updated_at ASC LIMIT ?",
            [$tenantId, $batchSize]
        );

        $confirmed = 0;
        $rejected  = 0;

        foreach ($rows as $row) {
            try {
                $status = $adapter->getStatus((string)$row['provider_ref']);
                if ($status['status'] === 'accepted') {
                    $this->db->statement(
                        "UPDATE tax_invoice_queue SET status='accepted', updated_at=NOW() WHERE id=?",
                        [$row['id']]
                    );
                    $this->db->statement(
                        "UPDATE invoices SET tax_invoice_status='accepted', updated_at=NOW() WHERE id=?",
                        [$row['invoice_id']]
                    );
                    $confirmed++;
                } elseif ($status['status'] === 'rejected') {
                    $this->db->statement(
                        "UPDATE tax_invoice_queue SET status='rejected', error_message=?, updated_at=NOW() WHERE id=?",
                        [$status['error'] ?? 'Rejected by eTIMS', $row['id']]
                    );
                    $this->db->statement(
                        "UPDATE invoices SET tax_invoice_status='rejected', updated_at=NOW() WHERE id=?",
                        [$row['invoice_id']]
                    );
                    $rejected++;
                }
            } catch (\Throwable $e) {
                $this->logger->error('TaxInvoiceService: poll error', ['queue_id' => $row['id'], 'error' => $e->getMessage()]);
            }
        }

        return ['confirmed' => $confirmed, 'rejected' => $rejected];
    }

    /**
     * Manually retry a failed queue row (admin action).
     */
    public function retryRow(int $queueId, int $tenantId): bool
    {
        $row = $this->db->selectOne(
            "SELECT * FROM tax_invoice_queue WHERE id=? AND tenant_id=? AND status='failed' LIMIT 1",
            [$queueId, $tenantId]
        );
        if (!$row) return false;

        // Reset retry so it can be picked up
        $this->db->statement(
            "UPDATE tax_invoice_queue SET status='pending', retry_count=0, next_retry_at=NULL, updated_at=NOW()
             WHERE id=?",
            [$queueId]
        );

        $adapter = $this->resolveAdapter($tenantId);
        if (!$adapter) return false;

        $row['retry_count'] = 0;
        $row['status']      = 'pending';
        return $this->processRow($row, $adapter, $tenantId);
    }

    /**
     * Enqueue a new invoice for tax submission.
     * Idempotent — if already queued returns existing queue id.
     */
    public function enqueue(int $invoiceId, int $tenantId): int
    {
        $existing = $this->db->scalar(
            "SELECT id FROM tax_invoice_queue WHERE invoice_id=? AND tenant_id=? AND status NOT IN ('rejected') LIMIT 1",
            [$invoiceId, $tenantId]
        );
        if ($existing) return (int)$existing;

        return $this->db->insert(
            "INSERT INTO tax_invoice_queue (tenant_id, invoice_id, status, retry_count, created_at, updated_at)
             VALUES (?,?,'pending',0,NOW(),NOW())",
            [$tenantId, $invoiceId]
        );
    }

    // ── Reads ─────────────────────────────────────────────────────────────────

    public function queuePage(int $tenantId, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $where    = 'tiq.tenant_id = ?';
        $bindings = [$tenantId];

        if (!empty($filters['status'])) {
            $where    .= ' AND tiq.status = ?';
            $bindings[] = $filters['status'];
        }

        $total  = (int)$this->db->scalar("SELECT COUNT(*) FROM tax_invoice_queue tiq WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $rows = $this->db->select(
            "SELECT tiq.*, i.invoice_number, i.total_minor, i.currency_code, c.name AS customer_name
             FROM tax_invoice_queue tiq
             LEFT JOIN invoices i ON i.id = tiq.invoice_id
             LEFT JOIN customers c ON c.id = i.customer_id
             WHERE {$where}
             ORDER BY tiq.created_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        $stats = $this->db->selectOne(
            "SELECT SUM(status='pending') AS pending, SUM(status='submitted') AS submitted,
                    SUM(status='accepted') AS accepted, SUM(status='failed') AS failed,
                    SUM(status='rejected') AS rejected
             FROM tax_invoice_queue WHERE tenant_id=?",
            [$tenantId]
        );

        return ['data' => $rows, 'total' => $total, 'page' => $page,
                'per_page' => $perPage, 'last_page' => (int)ceil($total / $perPage) ?: 1,
                'stats' => $stats ?? []];
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function markSubmitted(int $queueId, int $tenantId, array $result): void
    {
        $this->db->statement(
            "UPDATE tax_invoice_queue
             SET status='submitted', provider_ref=?, qr_code_data=?, signed_at=?,
                 error_message=NULL, updated_at=NOW()
             WHERE id=?",
            [$result['provider_ref'], $result['qr_code_data'], $result['signed_at'], $queueId]
        );
    }

    private function markFailed(int $queueId, int $tenantId, string $error, int $retryCount): void
    {
        $nextRetry = null;
        $backoff   = self::BACKOFF_MINUTES[$retryCount] ?? 120;
        $nextRetry = date('Y-m-d H:i:s', time() + $backoff * 60);

        $this->db->statement(
            "UPDATE tax_invoice_queue
             SET status='failed', error_message=?, retry_count=retry_count+1,
                 next_retry_at=?, updated_at=NOW()
             WHERE id=?",
            [mb_substr($error, 0, 1000), $nextRetry, $queueId]
        );

        $this->logger->warning('TaxInvoiceService: submission failed', [
            'queue_id' => $queueId, 'error' => $error, 'next_retry' => $nextRetry,
        ]);
    }

    /**
     * Build the normalised invoice payload for the adapter.
     * [VERIFY] field mappings match your KRA eTIMS payload requirements.
     */
    private function buildInvoicePayload(array $invoice, array $items): array
    {
        $lineItems = [];
        foreach ($items as $item) {
            $lineItems[] = [
                'name'              => $item['description'] ?? 'Service',
                'quantity'          => (float)($item['quantity'] ?? 1),
                'unit_price_minor'  => (int)($item['unit_price_minor'] ?? 0),
                'total_minor'       => (int)($item['total_minor'] ?? 0),
                'taxable_minor'     => (int)($item['taxable_minor'] ?? $item['total_minor'] ?? 0),
                'tax_minor'         => (int)($item['tax_minor'] ?? 0),
                'tax_type_code'     => $item['tax_type_code'] ?? 'A',   // [VERIFY] with KRA
            ];
        }

        return [
            'invoice_number'   => $invoice['invoice_number'],
            'invoice_date'     => substr($invoice['issued_at'] ?? date('Y-m-d'), 0, 10),
            'customer_name'    => $invoice['customer_name'] ?? '',
            'customer_pin'     => $invoice['customer_pin']  ?? '',
            'currency_code'    => $invoice['currency_code']  ?? 'KES',
            'total_minor'      => (int)$invoice['total_minor'],
            'tax_minor'        => (int)($invoice['tax_minor'] ?? 0),
            'taxable_minor'    => (int)($invoice['taxable_minor'] ?? $invoice['total_minor']),
            'payment_type_code'=> $invoice['payment_type'] ?? 'CASH',  // [VERIFY]
            'items'            => $lineItems,
        ];
    }

    private function resolveAdapter(int $tenantId): ?TaxInvoiceInterface
    {
        $country = $this->db->scalar(
            "SELECT country FROM tenants WHERE id=? LIMIT 1", [$tenantId]
        );

        // Only KE supported in Phase 9; others return null
        if (strtoupper((string)$country) !== 'KE') return null;

        $serial  = $this->db->scalar("SELECT value FROM tenant_settings WHERE tenant_id=? AND key='kra_etims_device_serial' LIMIT 1", [$tenantId]) ?? '';
        $pin     = $this->db->scalar("SELECT value FROM tenant_settings WHERE tenant_id=? AND key='kra_etims_taxpayer_pin' LIMIT 1", [$tenantId]) ?? '';
        $keyPath = $this->db->scalar("SELECT value FROM tenant_settings WHERE tenant_id=? AND key='kra_etims_private_key_path' LIMIT 1", [$tenantId]) ?? '';
        $sandbox = $this->db->scalar("SELECT value FROM tenant_settings WHERE tenant_id=? AND key='kra_etims_sandbox' LIMIT 1", [$tenantId]) !== 'false';

        if (!$serial || !$pin) return null;

        $pem = $keyPath && file_exists($keyPath) ? file_get_contents($keyPath) : '';

        return new KraTimsAdapter($serial, $pin, (string)$pem, $sandbox);
    }
}
