<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * ServicePlanModel — wraps the `service_plans` table.
 */
class ServicePlanModel extends BaseModel
{
    protected static string $table     = 'service_plans';
    protected static bool   $softDelete = true;

    public static function active(int $tenantId): array
    {
        return static::db()->select(
            "SELECT sp.*, wc.name AS category_name, wc.color AS category_color, wc.icon AS category_icon
             FROM service_plans sp
             LEFT JOIN waste_categories wc ON wc.id = sp.waste_category_id
             WHERE sp.tenant_id = ? AND sp.is_active = 1 AND sp.deleted_at IS NULL
             ORDER BY sp.sort_order, sp.name",
            [$tenantId]
        );
    }

    public static function withAddons(int $planId): array
    {
        $plan = static::findOrFail($planId);
        $plan['addons'] = static::db()->select(
            "SELECT * FROM plan_addons WHERE tenant_id = ? AND is_active = 1 ORDER BY name",
            [$plan['tenant_id']]
        );
        return $plan;
    }
}
