<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * PropertyModel — wraps the `properties` table.
 * Tenant-scoped, soft-deletable.
 */
class PropertyModel extends BaseModel
{
    protected static string $table     = 'properties';
    protected static bool   $softDelete = true;

    // ── Listing ───────────────────────────────────────────────────────────────

    /**
     * Paginated search. Joins customers for owner name.
     */
    public static function search(
        int    $tenantId,
        string $query    = '',
        array  $filters  = [],
        int    $page     = 1,
        int    $perPage  = 25
    ): array {
        $bindings = [$tenantId];
        $where    = ['p.tenant_id = ?', 'p.deleted_at IS NULL'];

        if ($query !== '') {
            $q        = '%' . $query . '%';
            $where[]  = '(p.plot_number LIKE ? OR p.building_name LIKE ? OR p.landmark LIKE ? OR p.plus_code LIKE ? OR c.name LIKE ?)';
            array_push($bindings, $q, $q, $q, $q, $q);
        }
        if (!empty($filters['billing_mode'])) {
            $where[]    = 'p.billing_mode = ?';
            $bindings[] = $filters['billing_mode'];
        }
        if (!empty($filters['estate_id'])) {
            $where[]    = 'p.estate_id = ?';
            $bindings[] = (int) $filters['estate_id'];
        }

        $whereSql = implode(' AND ', $where);
        $total    = (int) static::db()->scalar(
            "SELECT COUNT(*) FROM properties p LEFT JOIN customers c ON c.id = p.customer_id WHERE {$whereSql}",
            $bindings
        );

        $offset = ($page - 1) * $perPage;
        $data   = static::db()->select(
            "SELECT p.*, c.name AS owner_name, c.phone AS owner_phone,
                    e.name AS estate_name,
                    (SELECT COUNT(*) FROM property_units pu WHERE pu.property_id = p.id) AS unit_count
             FROM properties p
             LEFT JOIN customers c ON c.id = p.customer_id
             LEFT JOIN estates   e ON e.id = p.estate_id
             WHERE {$whereSql}
             ORDER BY p.id DESC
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

    /** Properties belonging to a specific customer (owner/landlord). */
    public static function forCustomer(int $customerId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT p.*,
                    (SELECT COUNT(*) FROM property_units pu WHERE pu.property_id = p.id) AS unit_count
             FROM properties p
             WHERE p.tenant_id = ? AND p.customer_id = ? AND p.deleted_at IS NULL
             ORDER BY p.building_name, p.plot_number",
            [$tenantId, $customerId]
        );
    }

    // ── Units ─────────────────────────────────────────────────────────────────

    public static function units(int $propertyId): array
    {
        return static::db()->select(
            "SELECT pu.*,
                    c.name AS occupant_name, c.phone AS occupant_phone,
                    uo.move_in, uo.move_out
             FROM property_units pu
             LEFT JOIN unit_occupancies uo ON uo.unit_id = pu.id AND uo.move_out IS NULL
             LEFT JOIN customers c ON c.id = uo.customer_id
             WHERE pu.property_id = ?
             ORDER BY pu.floor, pu.unit_number",
            [$propertyId]
        );
    }

    public static function createUnit(array $data): int
    {
        return static::db()->insert(
            "INSERT INTO property_units (tenant_id, property_id, unit_number, floor, type, status, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [
                $data['tenant_id'],
                $data['property_id'],
                $data['unit_number'],
                $data['floor']  ?? null,
                $data['type']   ?? null,
                $data['status'] ?? 'vacant',
                $data['notes']  ?? null,
            ]
        );
    }

    public static function updateUnit(int $unitId, array $data): void
    {
        static::db()->statement(
            "UPDATE property_units SET unit_number = ?, floor = ?, type = ?, status = ?, notes = ?, updated_at = NOW()
             WHERE id = ?",
            [$data['unit_number'], $data['floor'] ?? null, $data['type'] ?? null, $data['status'] ?? 'vacant', $data['notes'] ?? null, $unitId]
        );
    }

    // ── Occupancy ─────────────────────────────────────────────────────────────

    /** Full occupancy history for a unit (most recent first). */
    public static function occupancyHistory(int $unitId): array
    {
        return static::db()->select(
            "SELECT uo.*, c.name AS customer_name, c.phone AS customer_phone
             FROM unit_occupancies uo
             JOIN customers c ON c.id = uo.customer_id
             WHERE uo.unit_id = ?
             ORDER BY uo.move_in DESC",
            [$unitId]
        );
    }

    public static function assignOccupant(
        int    $tenantId,
        int    $unitId,
        int    $customerId,
        string $moveIn,
        ?string $notes = null
    ): int {
        // End any current occupancy
        static::db()->statement(
            "UPDATE unit_occupancies SET move_out = ? WHERE unit_id = ? AND move_out IS NULL",
            [$moveIn, $unitId]
        );

        $id = static::db()->insert(
            "INSERT INTO unit_occupancies (tenant_id, unit_id, customer_id, move_in, notes, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$tenantId, $unitId, $customerId, $moveIn, $notes]
        );

        static::db()->statement(
            "UPDATE property_units SET status = 'occupied', updated_at = NOW() WHERE id = ?",
            [$unitId]
        );

        return $id;
    }

    public static function vacateOccupant(int $unitId, string $moveOut): void
    {
        static::db()->statement(
            "UPDATE unit_occupancies SET move_out = ? WHERE unit_id = ? AND move_out IS NULL",
            [$moveOut, $unitId]
        );
        static::db()->statement(
            "UPDATE property_units SET status = 'vacant', updated_at = NOW() WHERE id = ?",
            [$unitId]
        );
    }

    // ── Landlord statement helper ─────────────────────────────────────────────

    /**
     * Per-unit payment status for a landlord statement.
     * Returns units with their latest invoice status and balance.
     */
    public static function landlordStatement(int $propertyId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT pu.id AS unit_id, pu.unit_number, pu.floor,
                    c.id AS customer_id, c.name AS customer_name, c.phone AS customer_phone,
                    uo.move_in,
                    COALESCE(SUM(inv.total_minor - inv.paid_minor), 0) AS outstanding_minor,
                    MAX(inv.status) AS last_invoice_status
             FROM property_units pu
             LEFT JOIN unit_occupancies uo ON uo.unit_id = pu.id AND uo.move_out IS NULL
             LEFT JOIN customers c ON c.id = uo.customer_id
             LEFT JOIN subscriptions s ON s.service_location_id IN (
                 SELECT id FROM service_locations WHERE property_id = pu.id AND unit_id = pu.id
             ) AND s.status = 'active'
             LEFT JOIN invoices inv ON inv.customer_id = c.id AND inv.tenant_id = ?
                 AND inv.status IN ('sent','partially_paid','overdue')
             WHERE pu.property_id = ?
             GROUP BY pu.id, c.id, uo.move_in
             ORDER BY pu.floor, pu.unit_number",
            [$tenantId, $propertyId]
        );
    }
}
