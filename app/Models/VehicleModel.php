<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * VehicleModel — wraps `vehicles`, `vehicle_maintenance`, `fuel_logs`.
 */
class VehicleModel extends BaseModel
{
    protected static string $table     = 'vehicles';
    protected static bool   $softDelete = true;

    public static function active(int $tenantId): array
    {
        return static::db()->select(
            "SELECT * FROM vehicles WHERE tenant_id = ? AND status = 'active' AND deleted_at IS NULL ORDER BY registration",
            [$tenantId]
        );
    }

    public static function allForTenant(int $tenantId, string $query = ''): array
    {
        $bindings = [$tenantId];
        $where    = 'v.tenant_id = ? AND v.deleted_at IS NULL';
        if ($query !== '') { $where .= ' AND (v.registration LIKE ? OR v.make LIKE ? OR v.model LIKE ?)'; $q = "%{$query}%"; array_push($bindings, $q, $q, $q); }

        return static::db()->select(
            "SELECT v.*,
                    (SELECT MAX(vm.performed_at) FROM vehicle_maintenance vm WHERE vm.vehicle_id = v.id) AS last_service,
                    (SELECT vm2.next_due_at FROM vehicle_maintenance vm2 WHERE vm2.vehicle_id = v.id ORDER BY vm2.performed_at DESC LIMIT 1) AS next_service
             FROM vehicles v WHERE {$where} ORDER BY v.registration",
            $bindings
        );
    }

    // ── Expiry alerts ─────────────────────────────────────────────────────────

    /** Vehicles with expiring insurance or inspection within $days days. */
    public static function expiringSoon(int $tenantId, int $days = 30): array
    {
        return static::db()->select(
            "SELECT *, 'insurance' AS alert_type, insurance_expiry AS alert_date
             FROM vehicles
             WHERE tenant_id = ? AND deleted_at IS NULL
               AND insurance_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
             UNION ALL
             SELECT *, 'inspection' AS alert_type, inspection_expiry AS alert_date
             FROM vehicles
             WHERE tenant_id = ? AND deleted_at IS NULL
               AND inspection_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
             ORDER BY alert_date ASC",
            [$tenantId, $days, $tenantId, $days]
        );
    }

    /** Latest maintenance records due or overdue within the alert window. */
    public static function maintenanceDueSoon(int $tenantId, int $days = 30): array
    {
        return static::db()->select(
            "SELECT vm.id, vm.vehicle_id, vm.type, vm.next_due_at, v.registration,
                    CASE WHEN vm.next_due_at < CURDATE() THEN 'overdue' ELSE 'due_soon' END AS alert_status
             FROM vehicle_maintenance vm
             JOIN vehicles v ON v.id=vm.vehicle_id AND v.tenant_id=vm.tenant_id AND v.deleted_at IS NULL
             WHERE vm.tenant_id=? AND vm.next_due_at IS NOT NULL
               AND vm.next_due_at <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
               AND NOT EXISTS (
                   SELECT 1 FROM vehicle_maintenance newer
                   WHERE newer.tenant_id=vm.tenant_id AND newer.vehicle_id=vm.vehicle_id
                     AND (newer.performed_at > vm.performed_at
                          OR (newer.performed_at=vm.performed_at AND newer.id > vm.id))
               )
             ORDER BY vm.next_due_at ASC, v.registration ASC",
            [$tenantId, $days]
        );
    }

    // ── Maintenance log ───────────────────────────────────────────────────────

    public static function maintenanceLog(int $vehicleId): array
    {
        return static::db()->select(
            "SELECT * FROM vehicle_maintenance WHERE vehicle_id = ? ORDER BY performed_at DESC",
            [$vehicleId]
        );
    }

    public static function addMaintenance(array $data): int
    {
        return static::db()->insert(
            "INSERT INTO vehicle_maintenance
                (tenant_id, vehicle_id, type, description, performed_at, next_due_at,
                 odometer_km, cost_minor, currency_code, vendor, notes, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())",
            [
                $data['tenant_id'], $data['vehicle_id'], $data['type'],
                $data['description'] ?? null, $data['performed_at'],
                $data['next_due_at'] ?? null, $data['odometer_km'] ?? null,
                $data['cost_minor'] ?? null, $data['currency_code'] ?? 'KES',
                $data['vendor'] ?? null, $data['notes'] ?? null,
            ]
        );
    }

    // ── Fuel log ──────────────────────────────────────────────────────────────

    public static function fuelLog(int $vehicleId): array
    {
        return static::db()->select(
            "SELECT fl.*, u.name AS driver_name
             FROM fuel_logs fl LEFT JOIN drivers d ON d.id = fl.driver_id
             LEFT JOIN users u ON u.id = d.user_id
             WHERE fl.vehicle_id = ? ORDER BY fl.fuelled_at DESC",
            [$vehicleId]
        );
    }

    public static function addFuelLog(array $data): int
    {
        return static::db()->insert(
            "INSERT INTO fuel_logs
                (tenant_id, vehicle_id, driver_id, litres, cost_minor, currency_code,
                 odometer_km, fuelled_at, station, notes, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,NOW())",
            [
                $data['tenant_id'], $data['vehicle_id'], $data['driver_id'] ?? null,
                $data['litres'], $data['cost_minor'], $data['currency_code'] ?? 'KES',
                $data['odometer_km'] ?? null, $data['fuelled_at'],
                $data['station'] ?? null, $data['notes'] ?? null,
            ]
        );
    }
}
