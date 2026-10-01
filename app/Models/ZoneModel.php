<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * ZoneModel — wraps the `zones` table.
 * Zones are geographic service areas (polygon or named area list).
 */
class ZoneModel extends BaseModel
{
    protected static string $table    = 'zones';
    protected static bool $softDelete = false;

    public static function active(int $tenantId): array
    {
        return static::db()->select(
            "SELECT z.*,
                    (SELECT COUNT(*) FROM routes r WHERE r.zone_id = z.id AND r.deleted_at IS NULL) AS route_count
             FROM zones z
             WHERE z.tenant_id = ? AND z.is_active = 1
             ORDER BY z.name",
            [$tenantId]
        );
    }

    public static function search(int $tenantId, string $query = ''): array
    {
        $bindings = [$tenantId];
        $where    = 'z.tenant_id = ?';

        if ($query !== '') {
            $where      .= ' AND z.name LIKE ?';
            $bindings[]  = '%' . $query . '%';
        }

        return static::db()->select(
            "SELECT z.*,
                    (SELECT COUNT(*) FROM routes r WHERE r.zone_id = z.id AND r.deleted_at IS NULL) AS route_count
             FROM zones z
             WHERE {$where}
             ORDER BY z.name",
            $bindings
        );
    }

    /** Zones with their admin_area info for map display. */
    public static function withAdminArea(int $tenantId): array
    {
        return static::db()->select(
            "SELECT z.*, a.name AS admin_area_name
             FROM zones z
             LEFT JOIN admin_areas a ON a.id = z.admin_area_id
             WHERE z.tenant_id = ? AND z.is_active = 1
             ORDER BY z.name",
            [$tenantId]
        );
    }
}
