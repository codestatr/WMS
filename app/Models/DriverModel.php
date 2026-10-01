<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * DriverModel — wraps `drivers` and `driver_safety_records`.
 */
class DriverModel extends BaseModel
{
    protected static string $table     = 'drivers';
    protected static bool   $softDelete = true;

    public static function active(int $tenantId): array
    {
        return static::db()->select(
            "SELECT d.*, u.name, u.email, u.phone AS user_phone, u.preferred_locale
             FROM drivers d JOIN users u ON u.id = d.user_id
             WHERE d.tenant_id = ? AND d.status = 'active' AND d.deleted_at IS NULL
             ORDER BY u.name",
            [$tenantId]
        );
    }

    public static function allForTenant(int $tenantId, string $query = ''): array
    {
        $bindings = [$tenantId];
        $where    = 'd.tenant_id = ? AND d.deleted_at IS NULL';
        if ($query !== '') {
            $where     .= ' AND (u.name LIKE ? OR d.licence_number LIKE ? OR d.phone LIKE ?)';
            $q          = "%{$query}%";
            array_push($bindings, $q, $q, $q);
        }
        return static::db()->select(
            "SELECT d.*, u.name, u.email, u.phone AS user_phone
             FROM drivers d JOIN users u ON u.id = d.user_id
             WHERE {$where} ORDER BY u.name",
            $bindings
        );
    }

    /** Drivers with expiring licences. */
    public static function expiringLicences(int $tenantId, int $days = 30): array
    {
        return static::db()->select(
            "SELECT d.*, u.name, u.phone AS user_phone
             FROM drivers d JOIN users u ON u.id = d.user_id
             WHERE d.tenant_id = ? AND d.deleted_at IS NULL
               AND d.licence_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
             ORDER BY d.licence_expiry ASC",
            [$tenantId, $days]
        );
    }

    // ── Safety records ────────────────────────────────────────────────────────

    public static function safetyRecords(int $driverId): array
    {
        return static::db()->select(
            "SELECT dsr.*, u.name AS issued_by_name
             FROM driver_safety_records dsr
             LEFT JOIN users u ON u.id = dsr.issued_by
             WHERE dsr.driver_id = ? ORDER BY dsr.issued_at DESC",
            [$driverId]
        );
    }

    public static function addSafetyRecord(array $data): int
    {
        return static::db()->insert(
            "INSERT INTO driver_safety_records
                (tenant_id, driver_id, type, description, issued_at, expires_at,
                 issued_by, document_path, notes, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,NOW())",
            [
                $data['tenant_id'], $data['driver_id'], $data['type'],
                $data['description'], $data['issued_at'],
                $data['expires_at'] ?? null, $data['issued_by'] ?? null,
                $data['document_path'] ?? null, $data['notes'] ?? null,
            ]
        );
    }

    /** Safety records expiring soon (for alert emails). */
    public static function expiringSafetyRecords(int $tenantId, int $days = 30): array
    {
        return static::db()->select(
            "SELECT dsr.*, u.name AS driver_name, u.phone AS driver_phone
             FROM driver_safety_records dsr
             JOIN drivers d ON d.id = dsr.driver_id
             JOIN users u ON u.id = d.user_id
             WHERE d.tenant_id = ? AND dsr.expires_at IS NOT NULL
               AND dsr.expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
             ORDER BY dsr.expires_at ASC",
            [$tenantId, $days]
        );
    }
}
