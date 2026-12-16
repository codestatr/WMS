<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;
use App\Helpers\PlusCode;

/**
 * ServiceLocationModel — wraps the `service_locations` table.
 * A service location is the physical point where waste is collected.
 * One customer may have multiple; linked to a property/unit optionally.
 */
class ServiceLocationModel extends BaseModel
{
    protected static string $table    = 'service_locations';
    protected static bool $softDelete = false;

    // ── Finders ───────────────────────────────────────────────────────────────

    public static function forCustomer(int $customerId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT sl.*,
                    p.building_name, p.plot_number, p.landmark AS property_landmark,
                    pu.unit_number
             FROM service_locations sl
             LEFT JOIN properties    p  ON p.id  = sl.property_id
             LEFT JOIN property_units pu ON pu.id = sl.unit_id
             WHERE sl.tenant_id = ? AND sl.customer_id = ?
             ORDER BY sl.is_primary DESC, sl.id ASC",
            [$tenantId, $customerId]
        );
    }

    /** List service locations available to a tenant, with their customer names. */
    public static function forTenant(int $tenantId): array
    {
        return static::db()->select(
            "SELECT sl.id, sl.customer_id, sl.label, sl.plus_code, c.name AS customer_name
             FROM service_locations sl
             JOIN customers c ON c.id=sl.customer_id AND c.tenant_id=sl.tenant_id
             WHERE sl.tenant_id=? AND c.deleted_at IS NULL
             ORDER BY c.name, sl.is_primary DESC, sl.label, sl.id",
            [$tenantId]
        );
    }

    public static function findByPlusCode(string $plusCode, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT * FROM service_locations WHERE tenant_id = ? AND plus_code = ? LIMIT 1",
            [$tenantId, strtoupper($plusCode)]
        );
    }

    // ── Create with auto Plus Code ────────────────────────────────────────────

    public static function createForCustomer(array $data): int
    {
        // Auto-generate Plus Code from lat/lng if absent
        if (empty($data['plus_code']) && !empty($data['lat']) && !empty($data['lng'])) {
            try {
                $data['plus_code'] = PlusCode::encode((float) $data['lat'], (float) $data['lng']);
            } catch (\Throwable) {}
        }

        if (!empty($data['plus_code'])) {
            $data['plus_code'] = strtoupper($data['plus_code']);
        }

        return static::create($data);
    }

    // ── Set primary ───────────────────────────────────────────────────────────

    public static function setPrimary(int $locationId, int $customerId, int $tenantId): void
    {
        static::db()->statement(
            "UPDATE service_locations SET is_primary = 0
             WHERE tenant_id = ? AND customer_id = ?",
            [$tenantId, $customerId]
        );
        static::db()->statement(
            "UPDATE service_locations SET is_primary = 1 WHERE id = ?",
            [$locationId]
        );
    }

    // ── Decode a Plus Code to coordinates (server-side) ───────────────────────

    public static function decodePlusCode(string $code): ?array
    {
        try {
            [$lat, $lng] = PlusCode::decode($code);
            return ['lat' => $lat, 'lng' => $lng, 'code' => strtoupper($code)];
        } catch (\Throwable) {
            return null;
        }
    }
}
