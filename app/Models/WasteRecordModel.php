<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * WasteRecordModel — wraps `waste_records` and `hazard_manifests`.
 */
class WasteRecordModel extends BaseModel
{
    protected static string $table    = 'waste_records';
    protected static bool $softDelete = false;

    public static function forTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $bindings = [$tenantId];
        $where    = 'wr.tenant_id = ?';

        if (!empty($filters['category_id'])) { $where .= ' AND wr.waste_category_id = ?'; $bindings[] = (int)$filters['category_id']; }
        if (!empty($filters['from']))         { $where .= ' AND wr.trip_date >= ?';        $bindings[] = $filters['from']; }
        if (!empty($filters['to']))           { $where .= ' AND wr.trip_date <= ?';        $bindings[] = $filters['to']; }
        if (!empty($filters['driver_id']))    { $where .= ' AND wr.driver_id = ?';         $bindings[] = (int)$filters['driver_id']; }

        $total  = (int) static::db()->scalar("SELECT COUNT(*) FROM waste_records wr WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $data = static::db()->select(
            "SELECT wr.*,
                    wc.name AS category_name, wc.color AS category_color, wc.icon AS category_icon,
                    df.name AS facility_name,
                    v.registration AS vehicle_reg,
                    u.name AS driver_name
             FROM waste_records wr
             LEFT JOIN waste_categories   wc ON wc.id = wr.waste_category_id
             LEFT JOIN disposal_facilities df ON df.id = wr.facility_id
             LEFT JOIN vehicles v ON v.id = wr.vehicle_id
             LEFT JOIN drivers  d ON d.id = wr.driver_id
             LEFT JOIN users    u ON u.id = d.user_id
             WHERE {$where}
             ORDER BY wr.trip_date DESC, wr.id DESC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        return ['data'=>$data,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    /** Tonnage totals by category for a date range. */
    public static function tonnageSummary(int $tenantId, string $from, string $to): array
    {
        return static::db()->select(
            "SELECT wc.name, wc.color, wc.icon,
                    COALESCE(SUM(wr.weight_kg) / 1000, 0) AS tonnes,
                    COALESCE(SUM(wr.co2e_diverted_kg) / 1000, 0) AS co2e_tonnes
             FROM waste_records wr
             JOIN waste_categories wc ON wc.id = wr.waste_category_id
             WHERE wr.tenant_id = ? AND wr.trip_date BETWEEN ? AND ?
             GROUP BY wc.id, wc.name, wc.color, wc.icon
             ORDER BY tonnes DESC",
            [$tenantId, $from, $to]
        );
    }

    /** Calculate and store CO2e from the category's emission factor. */
    public static function calculateCo2e(float $weightKg, int $categoryId): float
    {
        $factor = static::db()->scalar(
            "SELECT emission_factor FROM waste_categories WHERE id = ? LIMIT 1",
            [$categoryId]
        );
        if ($factor === null) return 0.0;
        return round($weightKg * (float) $factor / 1000, 4); // factor is per tonne, weight in kg
    }

    // ── Hazard manifests ──────────────────────────────────────────────────────

    public static function createManifest(array $data): int
    {
        return static::db()->insert(
            "INSERT INTO hazard_manifests
                (tenant_id, waste_record_id, consignment_no, generator_name, generator_address,
                 transporter_id, facility_id, waste_category_id, description,
                 quantity_kg, manifest_date, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,'draft',NOW(),NOW())",
            [
                $data['tenant_id'],
                $data['waste_record_id'] ?? null,
                $data['consignment_no'],
                $data['generator_name'],
                $data['generator_address'] ?? null,
                $data['transporter_id'] ?? null,
                $data['facility_id'] ?? null,
                $data['waste_category_id'],
                $data['description'],
                $data['quantity_kg'],
                $data['manifest_date'],
            ]
        );
    }

    public static function manifests(int $tenantId, array $filters = []): array
    {
        $bindings = [$tenantId];
        $where    = 'hm.tenant_id = ?';
        if (!empty($filters['status'])) { $where .= ' AND hm.status = ?'; $bindings[] = $filters['status']; }

        return static::db()->select(
            "SELECT hm.*, wc.name AS category_name, u.name AS driver_name
             FROM hazard_manifests hm
             LEFT JOIN waste_categories wc ON wc.id = hm.waste_category_id
             LEFT JOIN drivers d ON d.id = hm.transporter_id
             LEFT JOIN users   u ON u.id = d.user_id
             WHERE {$where}
             ORDER BY hm.manifest_date DESC",
            $bindings
        );
    }
}
