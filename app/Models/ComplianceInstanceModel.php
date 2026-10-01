<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * ComplianceInstanceModel — wraps `compliance_instances` and `compliance_documents`.
 */
class ComplianceInstanceModel extends BaseModel
{
    protected static string $table     = 'compliance_instances';
    protected static bool   $softDelete = false;

    public static function forTenant(int $tenantId, array $filters = []): array
    {
        $bindings = [$tenantId];
        $where    = 'ci.tenant_id = ?';

        if (!empty($filters['status'])) { $where .= ' AND ci.status = ?'; $bindings[] = $filters['status']; }
        if (!empty($filters['reference_type'])) { $where .= ' AND ci.reference_type = ?'; $bindings[] = $filters['reference_type']; }

        return static::db()->select(
            "SELECT ci.*, ct.name AS template_name, ct.category, ct.renewal_days,
                    ct.verify_note
             FROM compliance_instances ci
             JOIN compliance_templates ct ON ct.id = ci.template_id
             WHERE {$where}
             ORDER BY ci.expiry_date IS NULL ASC, ci.expiry_date ASC, ct.name ASC",
            $bindings
        );
    }

    public static function expiringSoon(int $tenantId, int $days = 30): array
    {
        return static::db()->select(
            "SELECT ci.*, ct.name AS template_name, ct.category,
                    ct.reminder_days, ct.verify_note
             FROM compliance_instances ci
             JOIN compliance_templates ct ON ct.id = ci.template_id
             WHERE ci.tenant_id = ?
               AND ci.status IN ('current','expiring_soon')
               AND ci.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
             ORDER BY ci.expiry_date ASC",
            [$tenantId, $days]
        );
    }

    /** Refresh computed status of all instances for a tenant. */
    public static function refreshStatuses(int $tenantId): void
    {
        static::db()->statement(
            "UPDATE compliance_instances
             SET status = CASE
               WHEN expiry_date IS NULL THEN 'current'
               WHEN expiry_date < CURDATE() THEN 'expired'
               WHEN expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'expiring_soon'
               ELSE 'current'
             END
             WHERE tenant_id = ? AND status NOT IN ('pending','exempted')",
            [$tenantId]
        );
    }

    // ── Documents ─────────────────────────────────────────────────────────────

    public static function documents(int $instanceId): array
    {
        return static::db()->select(
            "SELECT cd.*, u.name AS uploaded_by_name
             FROM compliance_documents cd
             LEFT JOIN users u ON u.id = cd.uploaded_by
             WHERE cd.instance_id = ? ORDER BY cd.uploaded_at DESC",
            [$instanceId]
        );
    }

    public static function addDocument(array $data): int
    {
        return static::db()->insert(
            "INSERT INTO compliance_documents
                (tenant_id, instance_id, name, file_path, uploaded_by, uploaded_at)
             VALUES (?,?,?,?,?,NOW())",
            [$data['tenant_id'], $data['instance_id'], $data['name'], $data['file_path'], $data['uploaded_by'] ?? null]
        );
    }
}
