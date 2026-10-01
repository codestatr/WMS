<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * ScheduleModel — wraps the `schedules` table.
 */
class ScheduleModel extends BaseModel
{
    protected static string $table    = 'schedules';
    protected static bool $softDelete = false;

    // ── Listing ───────────────────────────────────────────────────────────────

    public static function upcoming(int $tenantId, string $from, string $to, ?int $routeId = null): array
    {
        $bindings = [$tenantId, $from, $to];
        $extra    = '';
        if ($routeId !== null) { $extra = ' AND s.route_id = ?'; $bindings[] = $routeId; }

        return static::db()->select(
            "SELECT s.*,
                    r.name AS route_name, z.name AS zone_name, z.color AS zone_color,
                    v.registration AS vehicle_reg,
                    u.name AS driver_name
             FROM schedules s
             JOIN routes r ON r.id = s.route_id
             LEFT JOIN zones    z ON z.id = r.zone_id
             LEFT JOIN vehicles v ON v.id = s.vehicle_id
             LEFT JOIN drivers  d ON d.id = s.driver_id
             LEFT JOIN users    u ON u.id = d.user_id
             WHERE s.tenant_id = ?
               AND s.scheduled_date BETWEEN ? AND ?
               {$extra}
             ORDER BY s.scheduled_date ASC, r.name ASC",
            $bindings
        );
    }

    public static function forRoute(int $routeId, int $tenantId, int $limit = 30): array
    {
        return static::db()->select(
            "SELECT * FROM schedules
             WHERE tenant_id = ? AND route_id = ? AND scheduled_date >= CURDATE()
             ORDER BY scheduled_date ASC LIMIT ?",
            [$tenantId, $routeId, $limit]
        );
    }

    /** Check if a schedule already exists for this route on this date. */
    public static function existsForRoute(int $routeId, int $tenantId, string $date): bool
    {
        return (int) static::db()->scalar(
            "SELECT COUNT(*) FROM schedules WHERE tenant_id = ? AND route_id = ? AND scheduled_date = ?",
            [$tenantId, $routeId, $date]
        ) > 0;
    }

    /** Collection tasks generated from this schedule. */
    public static function tasks(int $scheduleId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT ct.*, sl.plus_code, sl.label AS location_label,
                    p.building_name, p.landmark, p.caretaker_phone,
                    c.name AS customer_name
             FROM collection_tasks ct
             LEFT JOIN service_locations sl ON sl.id = ct.service_location_id AND sl.tenant_id = ct.tenant_id
             LEFT JOIN properties p ON p.id = sl.property_id AND p.tenant_id = ct.tenant_id
             LEFT JOIN customers  c ON c.id = sl.customer_id AND c.tenant_id = ct.tenant_id
             WHERE ct.schedule_id = ? AND ct.tenant_id = ?
             ORDER BY ct.id ASC",
            [$scheduleId, $tenantId]
        );
    }
}
