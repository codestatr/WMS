<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\{BaseModel, Database};

/**
 * CollectorModel
 *
 * Wraps the `collectors` table and its related tables:
 *   collector_assignments, collector_earnings, collector_scores,
 *   payout_items, collection_tasks
 */
class CollectorModel extends BaseModel
{
    protected static string $table = 'collectors';

    /** Collectors available for task assignment. */
    public static function active(int $tenantId): array
    {
        return static::db()->select(
            "SELECT c.id, c.phone, u.name
             FROM collectors c
             JOIN users u ON u.id = c.user_id
             WHERE c.tenant_id = ? AND c.status = 'active' AND c.deleted_at IS NULL
               AND u.status = 'active' AND u.deleted_at IS NULL
             ORDER BY u.name",
            [$tenantId]
        );
    }

    // ── Finders ───────────────────────────────────────────────────────────────

    public static function findById(int $id, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT c.*, u.email, u.name AS name, u.name AS user_name, u.status AS user_status,
                    JSON_UNQUOTE(JSON_EXTRACT(c.zones, '$[0]')) AS zone_id,
                    z.name AS zone_name
             FROM collectors c
             LEFT JOIN users u ON u.id = c.user_id
             LEFT JOIN zones z ON z.id = JSON_UNQUOTE(JSON_EXTRACT(c.zones, '$[0]'))
                           AND z.tenant_id = c.tenant_id
             WHERE c.id = ? AND c.tenant_id = ? AND c.deleted_at IS NULL LIMIT 1",
            [$id, $tenantId]
        );
    }

    public static function findByPhone(string $phone, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT * FROM collectors WHERE phone = ? AND tenant_id = ? AND deleted_at IS NULL LIMIT 1",
            [$phone, $tenantId]
        );
    }

    /** Paginated list with optional filters. */
    public static function paginateForTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $where    = 'c.tenant_id = ? AND c.deleted_at IS NULL';
        $bindings = [$tenantId];

        if (!empty($filters['status'])) {
            $where    .= ' AND c.status = ?';
            $bindings[] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            $where    .= ' AND (u.name LIKE ? OR c.phone LIKE ? OR c.national_id LIKE ?)';
            $s         = '%' . $filters['search'] . '%';
            $bindings  = array_merge($bindings, [$s, $s, $s]);
        }
        if (!empty($filters['zone_id'])) {
            $where    .= ' AND JSON_CONTAINS(c.zones, ?)';
            $bindings[] = (string) (int) $filters['zone_id'];
        }

        $total  = (int) static::db()->scalar(
            "SELECT COUNT(*) FROM collectors c
             JOIN users u ON u.id = c.user_id
             WHERE {$where}", $bindings
        );
        $offset = ($page - 1) * $perPage;

        $rows = static::db()->select(
            "SELECT c.*, u.name AS name, u.name AS user_name, u.email,
                    JSON_UNQUOTE(JSON_EXTRACT(c.zones, '$[0]')) AS zone_id,
                    z.name AS zone_name,
                    COALESCE(pending_earn.total,0) AS pending_earnings_minor,
                    COALESCE(task_counts.completed,0) AS tasks_completed_total
             FROM collectors c
             LEFT JOIN users u ON u.id = c.user_id
             LEFT JOIN zones z ON z.id = JSON_UNQUOTE(JSON_EXTRACT(c.zones, '$[0]'))
                           AND z.tenant_id = c.tenant_id
             LEFT JOIN (
                 SELECT collector_id, SUM(amount_minor) AS total
                 FROM collector_earnings
                 WHERE status = 'pending' AND tenant_id = ?
                 GROUP BY collector_id
             ) pending_earn ON pending_earn.collector_id = c.id
             LEFT JOIN (
                 SELECT ca.collector_id, COUNT(*) AS completed
                 FROM collector_assignments ca
                 JOIN collection_tasks ct ON ct.id = ca.collection_task_id
                 WHERE ct.status = 'completed' AND ca.tenant_id = ?
                 GROUP BY ca.collector_id
             ) task_counts ON task_counts.collector_id = c.id
             WHERE {$where}
             ORDER BY u.name ASC
             LIMIT ? OFFSET ?",
            array_merge([$tenantId, $tenantId], $bindings, [$perPage, $offset])
        );

        return ['data' => $rows, 'total' => $total, 'page' => $page, 'per_page' => $perPage,
                'last_page' => (int) ceil($total / $perPage) ?: 1];
    }

    // ── Write operations ──────────────────────────────────────────────────────

    public static function createForTenant(int $tenantId, int $userId, array $data): int
    {
        return static::db()->insert(
            "INSERT INTO collectors
                (tenant_id, user_id, type, phone, alt_phone, national_id, zones,
                 status, registered_via, notes, created_at, updated_at)
             VALUES (?,?,'individual',?,?,?,?,'pending','web',?,NOW(),NOW())",
            [
                $tenantId, $userId, $data['phone'],
                $data['alt_phone']  ?? null,
                $data['national_id'] ?? null,
                !empty($data['zone_id']) ? json_encode([(int) $data['zone_id']]) : null,
                $data['notes']      ?? null,
            ]
        );
    }

    public static function updateForTenant(int $id, int $tenantId, array $data): void
    {
        static::db()->statement(
            "UPDATE collectors c
             JOIN users u ON u.id = c.user_id
             SET u.name=?, u.email=?, u.phone=?,
                 c.phone=?, c.alt_phone=?, c.national_id=?, c.zones=?, c.notes=?,
                 c.updated_at=NOW(), u.updated_at=NOW()
             WHERE c.id=? AND c.tenant_id=?",
            [
                trim($data['name']), !empty($data['email']) ? $data['email'] : null, $data['phone'], $data['phone'],
                $data['alt_phone']  ?? null,
                $data['national_id'] ?? null,
                !empty($data['zone_id']) ? json_encode([(int) $data['zone_id']]) : null,
                $data['notes']      ?? null,
                $id, $tenantId,
            ]
        );
    }

    public static function setStatus(int $id, int $tenantId, string $status): void
    {
        static::db()->statement(
            "UPDATE collectors c
             JOIN users u ON u.id = c.user_id
             SET c.status=?, u.status=CASE WHEN ?='inactive' THEN 'closed' ELSE ? END,
                 c.updated_at=NOW(), u.updated_at=NOW()
             WHERE c.id=? AND c.tenant_id=?",
            [$status, $status, $status, $id, $tenantId]
        );
    }

    public static function softDelete(int $id, int $tenantId): void
    {
        static::db()->statement(
            "UPDATE collectors c
             JOIN users u ON u.id = c.user_id
             SET c.deleted_at=NOW(), c.status='inactive', c.updated_at=NOW(),
                 u.status='closed', u.updated_at=NOW()
             WHERE c.id=? AND c.tenant_id=?",
            [$id, $tenantId]
        );
    }

    // ── Assignments ───────────────────────────────────────────────────────────

    /** Today's task assignments for a collector. */
    public static function todayAssignments(int $collectorId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT ca.*, ct.status AS task_status, ct.collected_at,
                    sl.plus_code, sl.address_json,
                    c.name AS customer_name, c.phone AS customer_phone
             FROM collector_assignments ca
             JOIN collection_tasks ct ON ct.id = ca.collection_task_id
             JOIN service_locations sl ON sl.id = ct.service_location_id
             LEFT JOIN customers c ON c.id = sl.customer_id
             WHERE ca.collector_id=? AND ca.tenant_id=? AND DATE(ca.assigned_at)=CURDATE()
               AND ca.status IN ('assigned','accepted','completed')
             ORDER BY ca.assigned_at ASC, ca.id ASC",
            [$collectorId, $tenantId]
        );
    }

    /** Assign a collection task to a collector. */
    public static function assign(int $collectorId, int $taskId, int $tenantId): void
    {
        static::db()->insert(
            "INSERT INTO collector_assignments
                (tenant_id, collector_id, collection_task_id, assigned_at)
             VALUES (?,?,?,NOW())",
            [$tenantId, $collectorId, $taskId]
        );
    }

    // ── Earnings ──────────────────────────────────────────────────────────────

    public static function earnings(int $collectorId, int $tenantId, int $limit = 50): array
    {
        return static::db()->select(
            "SELECT ce.*, ct.id AS task_id
             FROM collector_earnings ce
             LEFT JOIN collection_tasks ct
               ON ct.id = ce.reference_id
              AND ct.tenant_id = ce.tenant_id
              AND ce.reference_type = 'collection_task'
             WHERE ce.collector_id=? AND ce.tenant_id=?
             ORDER BY ce.created_at DESC LIMIT ?",
            [$collectorId, $tenantId, $limit]
        );
    }

    public static function pendingEarningsTotal(int $collectorId, int $tenantId): int
    {
        return (int) static::db()->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM collector_earnings
             WHERE collector_id=? AND tenant_id=? AND status='pending'",
            [$collectorId, $tenantId]
        );
    }

    /**
     * Credit an earning entry for a completed task.
     * Idempotent — if an entry already exists for this task+collector it is a no-op.
     */
    public static function creditEarning(
        int $collectorId, int $tenantId, int $taskId, int $amountMinor, string $type = 'collection'
    ): void {
        if ($amountMinor <= 0) return;

        $db = static::db();
        $db->transaction(static function (Database $db) use ($collectorId, $tenantId, $taskId, $amountMinor, $type): void {
            // Lock the collector row so concurrent completion callbacks cannot double-credit a task.
            $collectorExists = $db->scalar(
                "SELECT id FROM collectors WHERE id=? AND tenant_id=? FOR UPDATE",
                [$collectorId, $tenantId]
            );
            if (!$collectorExists) return;

            $exists = $db->scalar(
                "SELECT id FROM collector_earnings
                 WHERE collector_id=? AND tenant_id=? AND reference_type='collection_task'
                   AND reference_id=? LIMIT 1",
                [$collectorId, $tenantId, $taskId]
            );
            if ($exists) return;

            $balanceAfter = (int) $db->scalar(
                "SELECT COALESCE(SUM(amount_minor),0) FROM collector_earnings
                 WHERE collector_id=? AND tenant_id=? AND status IN ('pending','approved','paid')",
                [$collectorId, $tenantId]
            ) + $amountMinor;

            $db->insert(
                "INSERT INTO collector_earnings
                    (tenant_id, collector_id, type, amount_minor, balance_after,
                     reference_type, reference_id, description, status, created_at, updated_at)
                 VALUES (?,?,?,?,?,'collection_task',?,?,'pending',NOW(),NOW())",
                [$tenantId, $collectorId, $type, $amountMinor, $balanceAfter, $taskId,
                 'Earnings for collection task #' . $taskId]
            );
        });
    }

    /** Record a manager-approved manual earning as pending for payout. */
    public static function recordManualEarning(
        int $collectorId,
        int $tenantId,
        int $amountMinor,
        string $currencyCode,
        string $type,
        string $description
    ): void {
        if ($amountMinor <= 0) {
            throw new \InvalidArgumentException('Earning amount must be greater than zero.');
        }

        $db = static::db();
        $db->transaction(static function (Database $db) use (
            $collectorId, $tenantId, $amountMinor, $currencyCode, $type, $description
        ): void {
            $exists = $db->scalar(
                "SELECT id FROM collectors
                 WHERE id=? AND tenant_id=? AND deleted_at IS NULL FOR UPDATE",
                [$collectorId, $tenantId]
            );
            if (!$exists) {
                throw new \RuntimeException('Collector not found.');
            }

            $balanceAfter = (int) $db->scalar(
                "SELECT COALESCE(SUM(amount_minor),0) FROM collector_earnings
                 WHERE collector_id=? AND tenant_id=? AND status IN ('pending','approved','paid')",
                [$collectorId, $tenantId]
            ) + $amountMinor;

            $db->insert(
                "INSERT INTO collector_earnings
                    (tenant_id, collector_id, type, amount_minor, currency_code, balance_after,
                     reference_type, description, status, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,'manual',?,'pending',NOW(),NOW())",
                [$tenantId, $collectorId, $type, $amountMinor, $currencyCode, $balanceAfter,
                 mb_substr($description, 0, 255)]
            );
        });
    }

    // ── Scores ────────────────────────────────────────────────────────────────

    public static function latestScore(int $collectorId, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT * FROM collector_scores
             WHERE collector_id=? AND tenant_id=?
             ORDER BY period_start DESC, calculated_at DESC, id DESC LIMIT 1",
            [$collectorId, $tenantId]
        );
    }

    public static function scoreHistory(int $collectorId, int $tenantId, int $limit = 12): array
    {
        return static::db()->select(
            "SELECT * FROM collector_scores
             WHERE collector_id=? AND tenant_id=?
             ORDER BY period_start DESC, calculated_at DESC, id DESC LIMIT ?",
            [$collectorId, $tenantId, $limit]
        );
    }

    public static function upsertScore(int $collectorId, int $tenantId, array $data): void
    {
        $db = static::db();
        $completionPct = $data['tasks_assigned'] > 0
            ? round(($data['tasks_completed'] / $data['tasks_assigned']) * 100, 2) : 0;
        $existingId = $db->scalar(
            "SELECT id FROM collector_scores
             WHERE tenant_id=? AND collector_id=? AND period_start=? AND period_end=? LIMIT 1",
            [$tenantId, $collectorId, $data['period_start'], $data['period_end']]
        );

        if ($existingId) {
            $db->statement(
                "UPDATE collector_scores
                 SET completion_pct=?, complaint_count=?, sorting_quality_avg=?,
                     overall_score=?, calculated_at=NOW()
                 WHERE id=? AND tenant_id=?",
                [
                    $completionPct, $data['tasks_rejected'], $data['sorting_quality_avg'],
                    $data['overall_score'], (int) $existingId, $tenantId,
                ]
            );
            return;
        }

        $db->statement(
            "INSERT INTO collector_scores
                (tenant_id, collector_id, period_start, period_end, completion_pct,
                 complaint_count, sorting_quality_avg, overall_score, calculated_at)
             VALUES (?,?,?,?,?,?,?,?,NOW())",
            [
                $tenantId, $collectorId, $data['period_start'], $data['period_end'],
                $completionPct, $data['tasks_rejected'], $data['sorting_quality_avg'],
                $data['overall_score'],
            ]
        );
    }

    // ── Stats for show page ───────────────────────────────────────────────────

    public static function stats(int $collectorId, int $tenantId): array
    {
        $db = static::db();

        $tasks = $db->selectOne(
            "SELECT
                COUNT(*)                                          AS total_assigned,
                SUM(ct.status='completed')                        AS completed,
                SUM(ct.status='missed')                           AS missed,
                SUM(ct.status='skipped')                          AS skipped
             FROM collector_assignments ca
             JOIN collection_tasks ct ON ct.id = ca.collection_task_id
             WHERE ca.collector_id=? AND ca.tenant_id=?",
            [$collectorId, $tenantId]
        );

        $earningsLifetime = (int) $db->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM collector_earnings
             WHERE collector_id=? AND tenant_id=? AND status IN ('pending','paid')",
            [$collectorId, $tenantId]
        );

        $earningsPaid = (int) $db->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM collector_earnings
             WHERE collector_id=? AND tenant_id=? AND status='paid'",
            [$collectorId, $tenantId]
        );

        return array_merge((array) $tasks, [
            'earnings_lifetime_minor' => $earningsLifetime,
            'earnings_paid_minor'     => $earningsPaid,
            'earnings_pending_minor'  => $earningsLifetime - $earningsPaid,
        ]);
    }

    protected static function db(): Database
    {
        return Database::getInstance();
    }
}
