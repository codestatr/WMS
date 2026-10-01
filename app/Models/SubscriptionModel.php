<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;
use App\Core\Money;

/**
 * SubscriptionModel — wraps the `subscriptions` table.
 * Handles subscribe, upgrade, downgrade, pause, cancel, proration.
 */
class SubscriptionModel extends BaseModel
{
    protected static string $table     = 'subscriptions';
    protected static bool   $softDelete = true;

    // ── Listing ───────────────────────────────────────────────────────────────

    public static function forCustomer(int $customerId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT s.*, sp.name AS plan_name, sp.frequency, sp.billing_cycle, sp.payment_model,
                    sp.price_minor AS plan_price_minor,
                    sl.label AS location_label, sl.plus_code
             FROM subscriptions s
             JOIN service_plans sp ON sp.id = s.plan_id
             LEFT JOIN service_locations sl ON sl.id = s.service_location_id
             WHERE s.tenant_id = ? AND s.customer_id = ? AND s.deleted_at IS NULL
             ORDER BY s.status = 'active' DESC, s.created_at DESC",
            [$tenantId, $customerId]
        );
    }

    /** Search tenant subscriptions for the staff-wide subscription register. */
    public static function searchForTenant(
        int $tenantId,
        string $query = '',
        string $status = '',
        int $page = 1,
        int $perPage = 50
    ): array {
        $where = ['s.tenant_id = ?', 's.deleted_at IS NULL'];
        $bindings = [$tenantId];

        if ($query !== '') {
            $where[] = '(c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR sp.name LIKE ?)';
            $term = '%' . $query . '%';
            array_push($bindings, $term, $term, $term, $term);
        }

        if ($status !== '') {
            $where[] = 's.status = ?';
            $bindings[] = $status;
        }

        $whereSql = implode(' AND ', $where);
        $joins = "FROM subscriptions s
                  JOIN customers c ON c.id = s.customer_id AND c.tenant_id = s.tenant_id
                  JOIN service_plans sp ON sp.id = s.plan_id AND sp.tenant_id = s.tenant_id
                  LEFT JOIN service_locations sl ON sl.id = s.service_location_id AND sl.tenant_id = s.tenant_id";
        $total = (int) static::db()->scalar(
            "SELECT COUNT(*) {$joins} WHERE {$whereSql}",
            $bindings
        );

        $perPage = min(100, max(1, $perPage));
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $offset = ($page - 1) * $perPage;
        $rows = static::db()->select(
            "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone,
                    sp.name AS plan_name, sp.frequency, sp.billing_cycle, sp.payment_model,
                    sp.price_minor AS plan_price_minor,
                    sl.label AS location_label, sl.plus_code
             {$joins}
             WHERE {$whereSql}
             ORDER BY CASE s.status WHEN 'active' THEN 0 WHEN 'pending' THEN 1
                      WHEN 'paused' THEN 2 ELSE 3 END,
                      s.next_billing ASC, s.id DESC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        return [
            'data' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
        ];
    }

    public static function dueForBilling(int $tenantId, string $asOf): array
    {
        return static::db()->select(
            "SELECT s.*, c.name AS customer_name, c.email, c.phone,
                    sp.name AS plan_name, sp.price_minor, sp.billing_cycle, sp.payment_model
             FROM subscriptions s
             JOIN customers c ON c.id = s.customer_id
             JOIN service_plans sp ON sp.id = s.plan_id
             WHERE s.tenant_id = ? AND s.status = 'active'
               AND s.next_billing <= ? AND s.deleted_at IS NULL",
            [$tenantId, $asOf]
        );
    }

    // ── Lifecycle ─────────────────────────────────────────────────────────────

    /**
     * Subscribe a customer to a plan.
     */
    public static function subscribe(
        int    $tenantId,
        int    $customerId,
        int    $planId,
        ?int   $locationId,
        string $startDate,
        ?int   $priceOverrideMinor = null,
        int    $graceDays = 7,
        ?int   $createdBy = null
    ): int {
        $plan        = ServicePlanModel::findOrFail($planId);
        $nextBilling = self::computeNextBilling($startDate, $plan['billing_cycle']);

        return static::create([
            'tenant_id'            => $tenantId,
            'customer_id'          => $customerId,
            'plan_id'              => $planId,
            'service_location_id'  => $locationId,
            'status'               => 'active',
            'start_date'           => $startDate,
            'next_billing'         => $nextBilling,
            'currency_code'        => $plan['currency_code'],
            'price_override_minor' => $priceOverrideMinor,
            'grace_days'           => $graceDays,
            'auto_renew'           => 1,
            'created_by'           => $createdBy,
        ]);
    }

    /**
     * Cancel a subscription immediately or at period end.
     */
    public static function cancel(
        int    $subscriptionId,
        int    $tenantId,
        string $reason = '',
        bool   $immediate = false
    ): void {
        $update = ['status' => 'cancelled', 'cancellation_reason' => $reason];
        if ($immediate) {
            $update['end_date'] = date('Y-m-d');
        }
        static::update($update, ['id' => $subscriptionId, 'tenant_id' => $tenantId]);
    }

    /**
     * Pause a subscription until a given date.
     */
    public static function pause(int $subscriptionId, int $tenantId, string $pauseUntil): void
    {
        static::update(
            ['status' => 'paused', 'paused_until' => $pauseUntil],
            ['id' => $subscriptionId, 'tenant_id' => $tenantId]
        );
    }

    /**
     * Resume a paused subscription.
     */
    public static function resume(int $subscriptionId, int $tenantId): void
    {
        static::update(
            ['status' => 'active', 'paused_until' => null],
            ['id' => $subscriptionId, 'tenant_id' => $tenantId]
        );
    }

    /**
     * Upgrade or downgrade to a new plan.
     * Calculates prorated credit for the remaining billing period.
     *
     * @return array{new_id: int, proration_minor: int}
     */
    public static function changePlan(
        int $subscriptionId,
        int $tenantId,
        int $newPlanId,
        int $createdBy
    ): array {
        $current = static::findOrFail($subscriptionId);
        $newPlan = ServicePlanModel::findOrFail($newPlanId);

        // Proration: unused days of current billing period
        $today      = new \DateTime();
        $nextBill   = new \DateTime($current['next_billing'] ?? date('Y-m-d'));
        $daysLeft   = max(0, (int) $today->diff($nextBill)->days);
        $totalDays  = self::billingCycleDays($current['billing_cycle'] ?? 'monthly');
        $oldPrice   = $current['price_override_minor'] ?? static::db()->scalar(
            "SELECT price_minor FROM service_plans WHERE id = ?", [$current['plan_id']]
        );

        $prorationMinor = $totalDays > 0
            ? (int) round((int) $oldPrice * ($daysLeft / $totalDays))
            : 0;

        // Cancel old subscription
        static::cancel($subscriptionId, $tenantId, 'Plan change', true);

        // Create new subscription
        $newId = static::subscribe(
            $tenantId,
            (int) $current['customer_id'],
            $newPlanId,
            (int) ($current['service_location_id'] ?? 0) ?: null,
            date('Y-m-d'),
            null,
            (int) ($current['grace_days'] ?? 7),
            $createdBy
        );

        return ['new_id' => $newId, 'proration_minor' => $prorationMinor];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private static function computeNextBilling(string $startDate, string $cycle): string
    {
        $date = new \DateTime($startDate);
        match ($cycle) {
            'daily'   => $date->modify('+1 day'),
            'weekly'  => $date->modify('+1 week'),
            default   => $date->modify('+1 month'),
        };
        return $date->format('Y-m-d');
    }

    private static function billingCycleDays(string $cycle): int
    {
        return match ($cycle) {
            'daily'  => 1,
            'weekly' => 7,
            default  => 30,
        };
    }
}
