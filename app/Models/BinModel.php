<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * BinModel — wraps the `bins` table with lifecycle and QR helpers.
 */
class BinModel extends BaseModel
{
    protected static string $table     = 'bins';
    protected static bool   $softDelete = true;

    public static function allForTenant(int $tenantId, array $filters = []): array
    {
        $bindings = [$tenantId];
        $where    = 'b.tenant_id = ? AND b.deleted_at IS NULL';

        if (!empty($filters['status'])) {
            $where     .= ' AND b.status = ?';
            $bindings[] = $filters['status'];
        }
        if (!empty($filters['q'])) {
            $where     .= ' AND (b.code LIKE ? OR b.type LIKE ?)';
            $q          = '%' . $filters['q'] . '%';
            array_push($bindings, $q, $q);
        }

        return static::db()->select(
            "SELECT b.*,
                    sl.label AS location_label, sl.plus_code,
                    c.name AS customer_name
             FROM bins b
             LEFT JOIN service_locations sl ON sl.id = b.service_location_id
             LEFT JOIN customers c ON c.id = sl.customer_id
             WHERE {$where}
             ORDER BY b.status, b.code",
            $bindings
        );
    }

    public static function findByCode(string $code, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT * FROM bins WHERE tenant_id = ? AND code = ? AND deleted_at IS NULL LIMIT 1",
            [$tenantId, strtoupper($code)]
        );
    }

    /** Generate a unique bin code (8 char alphanumeric). */
    public static function generateCode(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // OLC-inspired, no ambiguous chars
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
            // Check for collision — extremely unlikely but correct
            $exists = static::db()->scalar(
                "SELECT COUNT(*) FROM bins WHERE code = ?", [$code]
            );
        } while ((int) $exists > 0);

        return $code;
    }

    /** Update fill level (manual entry with source tracking). */
    public static function updateFillLevel(int $binId, int $tenantId, int $pct, string $source = 'manual'): void
    {
        static::db()->statement(
            "UPDATE bins SET fill_level_pct = ?, fill_level_source = ?, fill_level_at = NOW(),
             updated_at = NOW() WHERE id = ? AND tenant_id = ?",
            [max(0, min(100, $pct)), $source, $binId, $tenantId]
        );
    }

    /** Bins with fill level above threshold (for IoT rules and manual alerts). */
    public static function highFill(int $tenantId, int $threshold = 80): array
    {
        return static::db()->select(
            "SELECT b.*, sl.plus_code, sl.label AS location_label, c.name AS customer_name
             FROM bins b
             LEFT JOIN service_locations sl ON sl.id = b.service_location_id
             LEFT JOIN customers c ON c.id = sl.customer_id
             WHERE b.tenant_id = ? AND b.status = 'deployed'
               AND b.fill_level_pct >= ? AND b.deleted_at IS NULL
             ORDER BY b.fill_level_pct DESC",
            [$tenantId, $threshold]
        );
    }

    /** Bins for a specific service location. */
    public static function atLocation(int $locationId): array
    {
        return static::db()->select(
            "SELECT * FROM bins WHERE service_location_id = ? AND deleted_at IS NULL ORDER BY type, code",
            [$locationId]
        );
    }
}
