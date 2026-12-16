<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * RouteModel — wraps the `routes` table plus route_stops sub-resource.
 */
class RouteModel extends BaseModel
{
    protected static string $table     = 'routes';
    protected static bool   $softDelete = true;

    // ── Listing ───────────────────────────────────────────────────────────────

    public static function findByIdWithDetails(int $id, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT r.*,
                    z.name AS zone_name, z.color AS zone_color,
                    v.registration AS vehicle_reg,
                    u.name AS driver_name,
                    (SELECT COUNT(*) FROM route_stops rs WHERE rs.route_id = r.id) AS stop_count
             FROM routes r
             LEFT JOIN zones    z ON z.id = r.zone_id
             LEFT JOIN vehicles v ON v.id = r.vehicle_id
             LEFT JOIN drivers  d ON d.id = r.driver_id
             LEFT JOIN users    u ON u.id = d.user_id
             WHERE r.id = ? AND r.tenant_id = ? AND r.deleted_at IS NULL",
            [$id, $tenantId]
        );
    }

    public static function forTenant(int $tenantId, string $query = '', ?int $zoneId = null): array
    {
        $bindings = [$tenantId];
        $where    = 'r.tenant_id = ? AND r.deleted_at IS NULL';

        if ($query !== '') {
            $where     .= ' AND r.name LIKE ?';
            $bindings[] = '%' . $query . '%';
        }
        if ($zoneId !== null) {
            $where     .= ' AND r.zone_id = ?';
            $bindings[] = $zoneId;
        }

        return static::db()->select(
            "SELECT r.*,
                    z.name AS zone_name, z.color AS zone_color,
                    v.registration AS vehicle_reg,
                    u.name AS driver_name,
                    (SELECT COUNT(*) FROM route_stops rs WHERE rs.route_id = r.id) AS stop_count
             FROM routes r
             LEFT JOIN zones    z ON z.id = r.zone_id
             LEFT JOIN vehicles v ON v.id = r.vehicle_id
             LEFT JOIN drivers  d ON d.id = r.driver_id
             LEFT JOIN users    u ON u.id = d.user_id
             WHERE {$where}
             ORDER BY z.name, r.name",
            $bindings
        );
    }

    // ── Stops sub-resource ────────────────────────────────────────────────────

    public static function stops(int $routeId): array
    {
        return static::db()->select(
            "SELECT rs.*,
                    sl.label AS location_label, sl.plus_code,
                    sl.lat, sl.lng,
                    p.building_name, p.plot_number, p.landmark, p.caretaker_name, p.caretaker_phone,
                    c.name AS customer_name, c.phone AS customer_phone
             FROM route_stops rs
             JOIN service_locations sl ON sl.id = rs.service_location_id
             LEFT JOIN properties p ON p.id = sl.property_id
             LEFT JOIN customers  c ON c.id = sl.customer_id
             WHERE rs.route_id = ?
             ORDER BY rs.sort_order ASC",
            [$routeId]
        );
    }

    /** Available service locations for a tenant, with human-readable labels. */
    public static function serviceLocations(int $tenantId): array
    {
        return static::db()->select(
            "SELECT sl.id, sl.label, sl.plus_code, c.name AS customer_name,
                    p.building_name, p.plot_number
             FROM service_locations sl
             JOIN customers c ON c.id = sl.customer_id AND c.tenant_id = sl.tenant_id
             LEFT JOIN properties p ON p.id = sl.property_id
             WHERE sl.tenant_id = ?
             ORDER BY c.name, sl.is_primary DESC, sl.label, sl.id",
            [$tenantId]
        );
    }

    public static function addStop(int $tenantId, int $routeId, int $locationId): int
    {
        $locationExists = static::db()->scalar(
            "SELECT COUNT(*) FROM service_locations WHERE id = ? AND tenant_id = ?",
            [$locationId, $tenantId]
        );
        if (!(int) $locationExists) {
            throw new \InvalidArgumentException('Service location not found for this tenant.');
        }

        $max = static::db()->scalar(
            "SELECT COALESCE(MAX(sort_order), 0) FROM route_stops WHERE route_id = ?",
            [$routeId]
        );

        return static::db()->insert(
            "INSERT INTO route_stops (tenant_id, route_id, service_location_id, sort_order, created_at, updated_at)
             VALUES (?, ?, ?, ?, NOW(), NOW())",
            [$tenantId, $routeId, $locationId, (int) $max + 10]
        );
    }

    public static function removeStop(int $stopId, int $routeId): void
    {
        static::db()->statement(
            "DELETE FROM route_stops WHERE id = ? AND route_id = ?",
            [$stopId, $routeId]
        );
    }

    /**
     * Reorder stops. $order is an array of stop IDs in desired order.
     * @param int[] $order
     */
    public static function reorderStops(int $routeId, array $order): void
    {
        foreach ($order as $position => $stopId) {
            static::db()->statement(
                "UPDATE route_stops SET sort_order = ?, updated_at = NOW()
                 WHERE id = ? AND route_id = ?",
                [($position + 1) * 10, (int) $stopId, $routeId]
            );
        }
    }

    // ── Double-booking check ──────────────────────────────────────────────────

    /**
     * Check if a vehicle or driver is already assigned to a different route
     * on the same scheduled dates.
     *
     * @return array{vehicle_conflict: bool, driver_conflict: bool}
     */
    public static function checkDoubleBooking(
        int     $tenantId,
        ?int    $vehicleId,
        ?int    $driverId,
        string  $date,
        ?int    $excludeScheduleId = null
    ): array {
        $result = ['vehicle_conflict' => false, 'driver_conflict' => false];

        if ($vehicleId !== null) {
            $q = "SELECT COUNT(*) FROM schedules s
                  JOIN routes r ON r.id = s.route_id
                  WHERE s.tenant_id = ? AND r.vehicle_id = ?
                    AND s.scheduled_date = ? AND s.status = 'scheduled'";
            $b = [$tenantId, $vehicleId, $date];
            if ($excludeScheduleId !== null) { $q .= ' AND s.id != ?'; $b[] = $excludeScheduleId; }
            $result['vehicle_conflict'] = (int) static::db()->scalar($q, $b) > 0;
        }

        if ($driverId !== null) {
            $q = "SELECT COUNT(*) FROM schedules s
                  JOIN routes r ON r.id = s.route_id
                  WHERE s.tenant_id = ? AND r.driver_id = ?
                    AND s.scheduled_date = ? AND s.status = 'scheduled'";
            $b = [$tenantId, $driverId, $date];
            if ($excludeScheduleId !== null) { $q .= ' AND s.id != ?'; $b[] = $excludeScheduleId; }
            $result['driver_conflict'] = (int) static::db()->scalar($q, $b) > 0;
        }

        return $result;
    }
}
