<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\{BaseModel, Database};

/**
 * BuybackModel — buyback_transactions table.
 * Records when a collector/individual sells sorted materials to an aggregation centre.
 */
class BuybackModel extends BaseModel
{
    protected static string $table = 'buyback_transactions';

    public static function paginateForTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $where    = 'bt.tenant_id=?';
        $bindings = [$tenantId];
        if (!empty($filters['centre_id']))   { $where .= ' AND bt.centre_id=?';   $bindings[] = (int)$filters['centre_id']; }
        if (!empty($filters['collector_id'])) { $where .= ' AND bt.collector_id=?'; $bindings[] = (int)$filters['collector_id']; }
        if (!empty($filters['from']))        { $where .= ' AND bt.weighed_at>=?'; $bindings[] = $filters['from']; }
        if (!empty($filters['to']))          { $where .= ' AND bt.weighed_at<=?'; $bindings[] = $filters['to'].' 23:59:59'; }

        $total  = (int)static::db()->scalar("SELECT COUNT(*) FROM buyback_transactions bt WHERE {$where}", $bindings);
        $offset = ($page-1)*$perPage;
        $rows   = static::db()->select(
            "SELECT bt.*,
                    ac.name AS centre_name,
                    wc.name AS category_name,
                    cu.name AS collector_name,
                    bt.weighed_at AS transacted_at,
                    CASE WHEN bt.collector_id IS NULL THEN NULLIF(SUBSTRING_INDEX(COALESCE(bt.notes,''),'\\n',1),'') ELSE NULL END AS seller_name
             FROM buyback_transactions bt
             LEFT JOIN aggregation_centres ac ON ac.id=bt.centre_id
             LEFT JOIN waste_categories   wc ON wc.id=bt.waste_category_id
             LEFT JOIN collectors         c  ON c.id=bt.collector_id
             LEFT JOIN users              cu ON cu.id=c.user_id
             WHERE {$where} ORDER BY bt.weighed_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage,$offset])
        );
        return ['data'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    public static function createForTenant(int $tenantId, array $data): int
    {
        $categoryId = (int)($data['waste_category_id'] ?? 0);
        $weightKg = (float)($data['weight_kg'] ?? 0);
        $materialName = static::db()->selectOne(
            "SELECT name FROM waste_categories WHERE id=? AND (tenant_id=? OR tenant_id IS NULL) LIMIT 1",
            [$categoryId, $tenantId]
        )['name'] ?? 'material';

        $id = static::db()->insert(
            "INSERT INTO buyback_transactions
                (tenant_id, centre_id, collector_id, waste_category_id, material_name, weight_kg, price_per_kg_minor,
                 total_minor, currency_code, payment_method, payment_ref, notes, recorded_by, weighed_at, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
            [
                $tenantId, $data['centre_id'], $data['collector_id'] ?? null, $categoryId, $materialName,
                $weightKg,
                (int)($data['price_minor_per_kg'] ?? 0),
                (int)($data['total_minor'] ?? 0),
                $data['currency_code'] ?? 'KES',
                $data['payment_method'] ?? 'cash',
                $data['provider_ref'] ?? $data['payment_ref'] ?? null,
                $data['notes'] ?? null,
                $data['recorded_by'] ?? null,
            ]
        );

        AggregationCentreModel::adjustStock(
            (int)$data['centre_id'], $tenantId,
            $categoryId, $weightKg
        );

        return $id;
    }

    public static function centreStats(int $centreId, int $tenantId): array
    {
        return static::db()->selectOne(
            "SELECT
                COUNT(*)                   AS transaction_count,
                COALESCE(SUM(weight_kg),0) AS total_kg,
                COALESCE(SUM(total_minor),0) AS total_paid_minor
             FROM buyback_transactions WHERE centre_id=? AND tenant_id=?",
            [$centreId,$tenantId]
        ) ?? [];
    }

    protected static function db(): Database { return Database::getInstance(); }
}
