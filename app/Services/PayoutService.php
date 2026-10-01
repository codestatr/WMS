<?php

declare(strict_types=1);

namespace App\Services;

use App\Adapters\Payment\AdapterRegistry;
use App\Core\{Database, Logger};
use App\Models\CollectorModel;

/**
 * PayoutService — payout batch lifecycle management.
 *
 * Lifecycle:
 *   draft → pending_approval → approved → processing → paid | failed | partial
 *
 * A batch groups all pending collector_earnings for a given date range.
 * Each batch row → payout_batches; each collector line → payout_items.
 * MoMo disbursement is attempted per item; failures are logged and retried.
 *
 * Money is always in minor units (integers). Currency from tenant config.
 */
class PayoutService
{
    public function __construct(
        private Database       $db,
        private AdapterRegistry $adapters,
        private Logger          $logger
    ) {}

    // ── Batch creation ────────────────────────────────────────────────────────

    /**
     * Create a new draft payout batch for all collectors with pending earnings
     * in the given period.
     *
     * @return int  New payout_batch id
     * @throws \RuntimeException if no pending earnings exist for the period
     */
    public function createBatch(
        int    $tenantId,
        string $periodStart,
        string $periodEnd,
        int    $createdBy
    ): int {
        [$batchId, $total, $itemCount, $currency] = $this->db->transaction(function (Database $db) use (
            $tenantId, $periodStart, $periodEnd, $createdBy
        ): array {
        // Find all pending earnings not already reserved by another payout batch.
        $rows = $db->select(
            "SELECT ce.collector_id,
                    u.name          AS collector_name,
                    c.phone         AS collector_phone,
                    SUM(ce.amount_minor) AS total_minor,
                    GROUP_CONCAT(ce.id) AS earning_ids
             FROM collector_earnings ce
             JOIN collectors c ON c.id = ce.collector_id
             JOIN users u ON u.id = c.user_id
             WHERE ce.tenant_id = ?
               AND ce.status = 'pending'
               AND ce.payout_batch_id IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM payout_items pi
                   WHERE pi.tenant_id=ce.tenant_id AND FIND_IN_SET(ce.id, pi.earning_ids)>0
               )
               AND DATE(ce.created_at) BETWEEN ? AND ?
             GROUP BY ce.collector_id, u.name, c.phone
             HAVING total_minor > 0",
            [$tenantId, $periodStart, $periodEnd]
        );

        if (empty($rows)) {
            throw new \RuntimeException('No pending earnings found for this period.');
        }

        $currency  = $this->tenantCurrency($tenantId);
        $total     = array_sum(array_column($rows, 'total_minor'));
        $reference = $this->generateReference($tenantId);

        $batchId = $db->insert(
            "INSERT INTO payout_batches
                (tenant_id, provider, reference, period_start, period_end,
                 currency_code, total_minor, item_count,
                 status, created_by, created_at, updated_at)
             VALUES (?,'mobile_money',?,?,?,?,?,?,'draft',?,NOW(),NOW())",
            [$tenantId, $reference, $periodStart, $periodEnd,
             $currency, $total, count($rows), $createdBy]
        );

        // Create payout items
        foreach ($rows as $row) {
            $payoutItemId = $db->insert(
                "INSERT INTO payout_items
                    (tenant_id, batch_id, payout_batch_id, collector_id, collector_phone,
                     msisdn, recipient_name, amount_minor, currency_code, status, earning_ids, created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,'pending',?,NOW())",
                [
                    $tenantId, $batchId, $batchId,
                    $row['collector_id'], $row['collector_phone'],
                    $row['collector_phone'], $row['collector_name'],
                    (int) $row['total_minor'], $currency,
                    $row['earning_ids'],
                ]
            );

            $earningIds = array_map('intval', explode(',', (string) $row['earning_ids']));
            $placeholders = implode(',', array_fill(0, count($earningIds), '?'));
            $reserved = $db->statement(
                "UPDATE collector_earnings
                 SET payout_batch_id=?, payout_item_id=?, updated_at=NOW()
                 WHERE tenant_id=? AND status='pending' AND payout_batch_id IS NULL
                   AND id IN ({$placeholders})",
                array_merge([$batchId, $payoutItemId, $tenantId], $earningIds)
            );
            if ($reserved !== count($earningIds)) {
                throw new \RuntimeException('One or more pending earnings have already been added to another payout batch.');
            }
        }

        return [$batchId, $total, count($rows), $currency];
        });

        $this->logger->info('PayoutService: batch created', [
            'batch_id'   => $batchId,
            'tenant_id'  => $tenantId,
            'items'      => $itemCount,
            'total'      => $total,
            'currency'   => $currency,
        ]);

        return $batchId;
    }

    // ── Approval ──────────────────────────────────────────────────────────────

    public function submitForApproval(int $batchId, int $tenantId, int $userId): void
    {
        $this->transitionBatch($batchId, $tenantId, 'draft', 'pending_approval',
            "UPDATE payout_batches SET status='pending_approval', submitted_at=NOW(), updated_at=NOW()
             WHERE id=? AND tenant_id=? AND status='draft'",
            [$batchId, $tenantId]
        );

        $this->logger->info('PayoutService: batch submitted for approval', [
            'batch_id' => $batchId, 'submitted_by' => $userId,
        ]);
    }

    public function approve(int $batchId, int $tenantId, int $approverId): void
    {
        $this->transitionBatch($batchId, $tenantId, 'pending_approval', 'approved',
            "UPDATE payout_batches SET status='approved', approved_by=?, approved_at=NOW(), updated_at=NOW()
             WHERE id=? AND tenant_id=? AND status='pending_approval'",
            [$approverId, $batchId, $tenantId]
        );

        $this->logger->info('PayoutService: batch approved', [
            'batch_id' => $batchId, 'approved_by' => $approverId,
        ]);
    }

    public function reject(int $batchId, int $tenantId, int $userId, string $reason = ''): void
    {
        $this->db->statement(
            "UPDATE payout_batches
             SET status='draft', rejection_note=?, updated_at=NOW()
             WHERE id=? AND tenant_id=? AND status='pending_approval'",
            [$reason, $batchId, $tenantId]
        );
    }

    // ── Disbursement ──────────────────────────────────────────────────────────

    /**
     * Disburse an approved batch via mobile money.
     * Processes items one-by-one; marks individual items paid/failed.
     * Batch status → 'paid', 'partial', or 'failed' based on outcomes.
     */
    public function disburse(int $batchId, int $tenantId): array
    {
        $batch = $this->db->selectOne(
            "SELECT * FROM payout_batches WHERE id=? AND tenant_id=? LIMIT 1",
            [$batchId, $tenantId]
        );

        if (!$batch || !in_array($batch['status'], ['approved', 'processing'], true)) {
            throw new \RuntimeException("Batch #{$batchId} must be approved before disbursement.");
        }

        // Mark an approved batch as processing. A processing batch can be resumed
        // after interruption; only items still pending are selected below.
        if ($batch['status'] === 'approved') {
            $this->db->statement(
                "UPDATE payout_batches SET status='processing', updated_at=NOW()
                 WHERE id=? AND tenant_id=? AND status='approved'",
                [$batchId, $tenantId]
            );
        }

        $items = $this->db->select(
            "SELECT * FROM payout_items WHERE payout_batch_id=? AND tenant_id=? AND status='pending'",
            [$batchId, $tenantId]
        );

        $paid   = 0;
        $failed = 0;
        $processing = 0;
        $errors = [];

        $adapter = $this->adapters->momoForTenant($tenantId);

        foreach ($items as $item) {
            try {
                $result = $adapter->b2cPayout(
                    (string) $item['collector_phone'],
                    (int) $item['amount_minor'],
                    'PAY-' . $batchId . '-' . $item['id']
                );
                if (($result['status'] ?? '') === 'pending' && !empty($result['request_id'])) {
                    $this->db->statement(
                        "UPDATE payout_items
                         SET status='processing', provider_ref=?, updated_at=NOW()
                         WHERE id=?",
                        [$result['request_id'], $item['id']]
                    );
                    $processing++;
                } else {
                    throw new \RuntimeException($result['error'] ?? 'Provider did not accept the payout request.');
                }
            } catch (\Throwable $e) {
                $this->db->statement(
                    "UPDATE payout_items
                     SET status='failed', error_message=?, updated_at=NOW()
                     WHERE id=?",
                    [mb_substr($e->getMessage(), 0, 500), $item['id']]
                );
                $failed++;
                $errors[] = "Collector #{$item['collector_id']}: " . $e->getMessage();
                $this->logger->error('PayoutService: item disbursement failed', [
                    'item_id'      => $item['id'],
                    'collector_id' => $item['collector_id'],
                    'error'        => $e->getMessage(),
                ]);
            }
        }

        // Re-read all item states, including requests still awaiting provider callbacks.
        $finalStatus = $this->refreshBatchStatus($batchId, $tenantId);

        $this->logger->info('PayoutService: disbursement complete', [
            'batch_id' => $batchId, 'paid' => $paid, 'failed' => $failed, 'status' => $finalStatus,
        ]);

        return ['status' => $finalStatus, 'paid' => $paid, 'processing' => $processing, 'failed' => $failed, 'errors' => $errors];
    }

    /**
     * Retry failed items in a partial/failed batch.
     */
    public function retryFailed(int $batchId, int $tenantId): array
    {
        // Reset failed items to pending
        $this->db->statement(
            "UPDATE payout_items SET status='pending', error_message=NULL, updated_at=NOW()
             WHERE payout_batch_id=? AND tenant_id=? AND status='failed'",
            [$batchId, $tenantId]
        );
        $this->db->statement(
            "UPDATE payout_batches SET status='approved', updated_at=NOW()
             WHERE id=? AND tenant_id=? AND status IN ('failed','partial')",
            [$batchId, $tenantId]
        );

        return $this->disburse($batchId, $tenantId);
    }

    // ── Manual mark paid (bank transfer, cash) ────────────────────────────────

    public function markItemPaidManually(
        int    $itemId,
        int    $tenantId,
        string $method,
        string $reference,
        int    $userId
    ): void {
        $method = trim($method);
        $reference = trim($reference);
        if (!in_array($method, ['bank_transfer', 'cash', 'mobile_money'], true)) {
            throw new \RuntimeException('Choose a valid manual payment method.');
        }
        if ($reference === '' || mb_strlen($reference) > 200) {
            throw new \RuntimeException('Enter a payment receipt or reference (up to 200 characters).');
        }

        $this->db->transaction(function (Database $db) use ($itemId, $tenantId, $method, $reference, $userId): void {
            $item = $db->selectOne(
                "SELECT pi.*, pb.status AS batch_status
                 FROM payout_items pi
                 JOIN payout_batches pb ON pb.id=pi.batch_id AND pb.tenant_id=pi.tenant_id
                 WHERE pi.id=? AND pi.tenant_id=? LIMIT 1 FOR UPDATE",
                [$itemId, $tenantId]
            );
            if (!$item) throw new \RuntimeException("Payout item #{$itemId} not found.");

            $batchAllowsReconciliation = in_array($item['batch_status'], ['approved', 'processing', 'partial', 'failed'], true);
            if (!$batchAllowsReconciliation || !in_array($item['status'], ['pending', 'processing', 'failed'], true)) {
                throw new \RuntimeException('Only unpaid items in an approved or active payout batch can be recorded as manually paid.');
            }

            $changed = $db->statement(
                "UPDATE payout_items
                 SET status='paid', provider_ref=?, payment_method=?, paid_at=NOW(),
                     paid_by=?, updated_at=NOW()
                 WHERE id=? AND tenant_id=? AND status=?",
                [$reference, $method, $userId, $itemId, $tenantId, $item['status']]
            );
            if ($changed !== 1) {
                throw new \RuntimeException('This payout item changed before it could be marked paid. Refresh and try again.');
            }

            $this->markEarningsPaid($item, $tenantId, (int) $item['payout_batch_id']);
            $this->refreshBatchStatus((int) $item['payout_batch_id'], $tenantId);
        });
    }

    // ── Read helpers ──────────────────────────────────────────────────────────

    public function getBatch(int $batchId, int $tenantId): ?array
    {
        $batch = $this->db->selectOne(
            "SELECT pb.*,
                    u_created.name  AS created_by_name,
                    u_approved.name AS approved_by_name
             FROM payout_batches pb
             LEFT JOIN users u_created  ON u_created.id  = pb.created_by
             LEFT JOIN users u_approved ON u_approved.id = pb.approved_by
             WHERE pb.id=? AND pb.tenant_id=? LIMIT 1",
            [$batchId, $tenantId]
        );
        if (!$batch) return null;

        $batch['items'] = $this->db->select(
            "SELECT pi.*, u.name AS collector_name, c.phone AS phone
             FROM payout_items pi
             LEFT JOIN collectors c ON c.id = pi.collector_id
             LEFT JOIN users u ON u.id = c.user_id
             WHERE pi.payout_batch_id=? AND pi.tenant_id=?
             ORDER BY u.name ASC",
            [$batchId, $tenantId]
        );

        return $batch;
    }

    public function paginate(int $tenantId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $where    = 'pb.tenant_id = ?';
        $bindings = [$tenantId];

        if (!empty($filters['status'])) {
            $where    .= ' AND pb.status = ?';
            $bindings[] = $filters['status'];
        }
        if (!empty($filters['from'])) {
            $where    .= ' AND pb.period_start >= ?';
            $bindings[] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where    .= ' AND pb.period_end <= ?';
            $bindings[] = $filters['to'];
        }

        $total  = (int) $this->db->scalar("SELECT COUNT(*) FROM payout_batches pb WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $rows = $this->db->select(
            "SELECT pb.*, u.name AS created_by_name
             FROM payout_batches pb
             LEFT JOIN users u ON u.id = pb.created_by
             WHERE {$where}
             ORDER BY pb.created_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        return ['data' => $rows, 'total' => $total, 'page' => $page,
                'per_page' => $perPage, 'last_page' => (int) ceil($total / $perPage) ?: 1];
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function markEarningsPaid(array $item, int $tenantId, int $batchId): void
    {
        if (empty($item['earning_ids'])) return;
        $ids = array_map('intval', explode(',', $item['earning_ids']));
        if (empty($ids)) return;

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $this->db->statement(
            "UPDATE collector_earnings
             SET status='paid', payout_batch_id=?, payout_item_id=COALESCE(payout_item_id, ?),
                 paid_at=COALESCE(paid_at,NOW()), updated_at=NOW()
             WHERE id IN ({$placeholders}) AND tenant_id=? AND status IN ('pending','approved','paid')",
            array_merge([$batchId, (int) $item['id']], $ids, [$tenantId])
        );
    }

    private function refreshBatchStatus(int $batchId, int $tenantId): string
    {
        $counts = $this->db->selectOne(
            "SELECT
                SUM(status IN ('pending','processing')) AS pending_count,
                SUM(status='paid')    AS paid_count,
                SUM(status='failed')  AS failed_count
             FROM payout_items WHERE payout_batch_id=? AND tenant_id=?",
            [$batchId, $tenantId]
        );

        $pending = (int) ($counts['pending_count'] ?? 0);
        $paid = (int) ($counts['paid_count'] ?? 0);
        $failed = (int) ($counts['failed_count'] ?? 0);
        $status = $pending > 0 ? 'processing'
            : ($failed === 0 ? 'paid' : ($paid === 0 ? 'failed' : 'partial'));

        $this->db->statement(
            "UPDATE payout_batches SET status=?,
                 paid_at=IF(?='paid',COALESCE(paid_at,NOW()),paid_at), updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$status, $status, $batchId, $tenantId]
        );
        return $status;
    }

    private function transitionBatch(
        int $batchId, int $tenantId,
        string $from, string $to,
        string $sql, array $bindings
    ): void {
        $affected = $this->db->statement($sql, $bindings);
        if ($affected === 0) {
            throw new \RuntimeException(
                "Cannot transition batch #{$batchId} from '{$from}' to '{$to}' — wrong current status."
            );
        }
    }

    private function generateReference(int $tenantId): string
    {
        $prefix = 'PAY';
        $seq    = (int) $this->db->scalar(
            "SELECT COUNT(*)+1 FROM payout_batches WHERE tenant_id=?", [$tenantId]
        );
        return $prefix . '-' . date('Ymd') . '-' . str_pad((string)$seq, 4, '0', STR_PAD_LEFT);
    }

    private function tenantCurrency(int $tenantId): string
    {
        return (string)($this->db->scalar(
            "SELECT currency_code FROM tenants WHERE id=? LIMIT 1", [$tenantId]
        ) ?? 'KES');
    }
}
