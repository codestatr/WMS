<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * ComplianceTemplateModel — wraps `compliance_templates`.
 */
class ComplianceTemplateModel extends BaseModel
{
    protected static string $table    = 'compliance_templates';
    protected static bool $softDelete = false;
    protected static bool $tenantScoped = false; // templates can be global (tenant_id NULL)

    public static function forTenant(int $tenantId, string $country = ''): array
    {
        $bindings = [$tenantId, $tenantId];
        $extra    = '';
        if ($country) { $extra = ' AND ct.country = ?'; $bindings[] = $country; }

        return static::db()->select(
            "SELECT * FROM compliance_templates ct
             WHERE (ct.tenant_id = ? OR ct.tenant_id IS NULL) AND ct.is_active = 1 {$extra}
             ORDER BY ct.category, ct.name",
            $bindings
        );
    }
}
