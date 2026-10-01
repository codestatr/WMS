<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * PickupRequestModel — wraps the `pickup_requests` table.
 * Workflow: requested → quoted → approved → scheduled → in_progress → completed | cancelled
 */
class PickupRequestModel extends BaseModel
{
    protected static string $table     = 'pickup_requests';
    protected static bool   $softDelete = true;

    public const STATUSES = [
        'requested', 'quoted', 'approved', 'scheduled',
        'in_progress', 'completed', 'cancelled',
    ];

    public const VALID_TRANSITIONS = [
        'requested'   => ['quoted', 'cancelled'],
        'quoted'      => ['approved', 'cancelled'],
        'approved'    => ['scheduled', 'cancelled'],
        'scheduled'   => ['in_progress', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
        'completed'   => [],
        'cancelled'   => [],
    ];

    // ── Listing ───────────────────────────────────────────────────────────────

    public static function forTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $bindings = [$tenantId];
        $where    = 'pr.tenant_id = ? AND pr.deleted_at IS NULL';

        if (!empty($filters['status'])) {
            $where     .= ' AND pr.status = ?';
            $bindings[] = $filters['status'];
        }
        if (!empty($filters['type'])) {
            $where     .= ' AND pr.type = ?';
            $bindings[] = $filters['type'];
        }
        if (!empty($filters['q'])) {
            $where     .= ' AND (c.name LIKE ? OR c.phone LIKE ?)';
            $q          = '%' . $filters['q'] . '%';
            array_push($bindings, $q, $q);
        }

        $total  = (int) static::db()->scalar(
            "SELECT COUNT(*) FROM pickup_requests pr
             JOIN customers c ON c.id = pr.customer_id
             WHERE {$where}",
            $bindings
        );

        $offset = ($page - 1) * $perPage;
        $data   = static::db()->select(
            "SELECT pr.*,
                    c.name AS customer_name, c.phone AS customer_phone,
                    sl.plus_code, sl.label AS location_label, sl.notes AS location_address
             FROM pickup_requests pr
             JOIN customers c ON c.id = pr.customer_id
             LEFT JOIN service_locations sl ON sl.id = pr.service_location_id
             WHERE {$where}
             ORDER BY pr.created_at DESC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        return [
            'data'      => $data,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int) ceil($total / $perPage) ?: 1,
        ];
    }

    public static function forCustomer(int $customerId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT * FROM pickup_requests
             WHERE tenant_id = ? AND customer_id = ? AND deleted_at IS NULL
             ORDER BY created_at DESC",
            [$tenantId, $customerId]
        );
    }

    // ── Workflow transitions ──────────────────────────────────────────────────

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::VALID_TRANSITIONS[$from] ?? [], true);
    }

    public static function transition(
        int    $id,
        int    $tenantId,
        string $newStatus,
        array  $extra = []
    ): bool {
        $row = static::findBy(['id' => $id, 'tenant_id' => $tenantId]);
        if (!$row) return false;

        if (!self::canTransition($row['status'], $newStatus)) {
            throw new \InvalidArgumentException(
                "Cannot transition pickup request from '{$row['status']}' to '{$newStatus}'."
            );
        }

        $update = array_merge(['status' => $newStatus], $extra);
        static::update($update, ['id' => $id, 'tenant_id' => $tenantId]);
        return true;
    }

    // ── Missed pickup → auto-re-collection ───────────────────────────────────

    /** Find completed collection tasks that were marked missed/skipped and have no re-collection task. */
    public static function missedWithoutReschedule(int $tenantId): array
    {
        return static::db()->select(
            "SELECT ct.*,
                    sl.customer_id, sl.plus_code,
                    c.name AS customer_name, c.phone AS customer_phone
             FROM collection_tasks ct
             JOIN service_locations sl ON sl.id = ct.service_location_id
             JOIN customers c ON c.id = sl.customer_id
             WHERE ct.tenant_id = ? AND ct.status = 'missed'
               AND NOT EXISTS (
                   SELECT 1 FROM pickup_requests pr
                   WHERE pr.customer_id = sl.customer_id
                     AND pr.tenant_id = ct.tenant_id
                     AND pr.type = 'missed_collection'
                     AND pr.status NOT IN ('cancelled','completed')
               )
             ORDER BY ct.updated_at DESC",
            [$tenantId]
        );
    }
}
