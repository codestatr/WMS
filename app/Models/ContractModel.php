<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * ContractModel — wraps the `contracts` table.
 * Commercial contracts with term dates, custom pricing, signed doc uploads.
 */
class ContractModel extends BaseModel
{
    protected static string $table     = 'contracts';
    protected static bool   $softDelete = true;

    public static function forCustomer(int $customerId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT c.*, sp.name AS plan_name
             FROM contracts c
             LEFT JOIN subscriptions s  ON s.id = c.subscription_id
             LEFT JOIN service_plans sp ON sp.id = s.plan_id
             WHERE c.tenant_id = ? AND c.customer_id = ? AND c.deleted_at IS NULL
             ORDER BY c.start_date DESC",
            [$tenantId, $customerId]
        );
    }

    /** Contracts expiring within the next N days. */
    public static function expiringSoon(int $tenantId, int $days = 30): array
    {
        return static::db()->select(
            "SELECT c.*, cust.name AS customer_name, cust.email, cust.phone
             FROM contracts c
             JOIN customers cust ON cust.id = c.customer_id
             WHERE c.tenant_id = ? AND c.status = 'active'
               AND c.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
               AND c.deleted_at IS NULL
             ORDER BY c.end_date ASC",
            [$tenantId, $days]
        );
    }
}
