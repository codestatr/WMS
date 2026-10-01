<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\{BaseModel, Database};

/**
 * AggregationCentreModel — aggregation_centres, material_price_lists, material_stock tables.
 */
class AggregationCentreModel extends BaseModel
{
    protected static string $table = 'aggregation_centres';

    // ── Centres ───────────────────────────────────────────────────────────────

    public static function paginateForTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $where    = 'ac.tenant_id = ?';
        $bindings = [$tenantId];
        if (($filters['status'] ?? '') === 'active') $where .= ' AND ac.is_active=1';
        elseif (in_array(($filters['status'] ?? ''), ['inactive','closed'], true)) $where .= ' AND ac.is_active=0';
        if (!empty($filters['search'])) {
            $where .= ' AND (ac.name LIKE ? OR aa.name LIKE ?)';
            $s = '%'.$filters['search'].'%'; $bindings = array_merge($bindings, [$s,$s]);
        }
        $total  = (int)static::db()->scalar("SELECT COUNT(*) FROM aggregation_centres ac LEFT JOIN admin_areas aa ON aa.id=ac.admin_area_id WHERE {$where}", $bindings);
        $offset = ($page-1)*$perPage;
        $rows   = static::db()->select(
            "SELECT ac.*, COALESCE(aa.name, ac.notes, '-') AS location_name,
                    CASE WHEN ac.is_active=1 THEN 'active' ELSE 'inactive' END AS status,
                    COALESCE(SUM(ms.quantity_kg),0) AS total_stock_kg,
                    (SELECT COUNT(*) FROM buyback_transactions bt WHERE bt.centre_id=ac.id AND bt.tenant_id=ac.tenant_id) AS transaction_count
             FROM aggregation_centres ac
             LEFT JOIN admin_areas aa ON aa.id=ac.admin_area_id
             LEFT JOIN material_stock ms ON ms.centre_id=ac.id AND ms.tenant_id=ac.tenant_id
             WHERE {$where} GROUP BY ac.id, aa.name ORDER BY ac.name ASC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );
        return ['data'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    public static function findById(int $id, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT ac.*, COALESCE(aa.name, ac.notes, '-') AS location_name,
                    CASE WHEN ac.is_active=1 THEN 'active' ELSE 'inactive' END AS status
             FROM aggregation_centres ac LEFT JOIN admin_areas aa ON aa.id=ac.admin_area_id
             WHERE ac.id=? AND ac.tenant_id=? LIMIT 1", [$id,$tenantId]
        );
    }

    public static function createForTenant(int $tenantId, array $data): int
    {
        return static::db()->insert(
            "INSERT INTO aggregation_centres
                (tenant_id, name, admin_area_id, lat, lng, contact_name, contact_phone, is_active, notes, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,1,?,NOW(),NOW())",
            [$tenantId, $data['name'], $data['admin_area_id']??null, $data['lat']??null, $data['lng']??null,
             $data['contact_name']??null, $data['contact_phone']??null, trim(($data['location_name']??'') . ' ' . ($data['notes']??'')) ?: null]
        );
    }

    public static function updateForTenant(int $id, int $tenantId, array $data): void
    {
        static::db()->statement(
            "UPDATE aggregation_centres SET name=?,contact_name=?,contact_phone=?,is_active=?,notes=?,updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$data['name'],$data['contact_name']??null,$data['contact_phone']??null,
             ($data['status']??'active') === 'active' ? 1 : 0, trim(($data['location_name']??'') . ' ' . ($data['notes']??'')) ?: null,$id,$tenantId]
        );
    }

    // ── Material price lists ──────────────────────────────────────────────────

    public static function priceLists(int $centreId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT mpl.*, mpl.price_per_kg_minor AS price_minor_per_kg, wc.name AS category_name FROM material_price_lists mpl
             LEFT JOIN waste_categories wc ON wc.id=mpl.waste_category_id
             WHERE mpl.centre_id=? AND mpl.tenant_id=? AND mpl.is_active=1
             ORDER BY wc.name ASC, mpl.valid_from DESC",
            [$centreId, $tenantId]
        );
    }

    public static function upsertPrice(int $centreId, int $tenantId, array $data): int
    {
        $categoryId = (int)($data['waste_category_id'] ?? 0);
        $material = static::db()->selectOne(
            "SELECT name FROM waste_categories WHERE id=? AND (tenant_id=? OR tenant_id IS NULL) LIMIT 1",
            [$categoryId, $tenantId]
        );

        $materialName = $material['name'] ?? 'material';
        $priceMinor = (int)($data['price_minor_per_kg'] ?? $data['price_per_kg_minor'] ?? 0);
        $validFrom = $data['effective_from'] ?? $data['valid_from'] ?? date('Y-m-d');
        $validUntil = $data['effective_to'] ?? $data['valid_until'] ?? null;
        $currency = $data['currency_code'] ?? 'KES';

        return static::db()->insert(
            "INSERT INTO material_price_lists
                (tenant_id, centre_id, waste_category_id, material_name, price_per_kg_minor, currency_code,
                 valid_from, valid_until, is_active, created_at)
             VALUES (?,?,?,?,?,?,?, ?,1,NOW())",
            [$tenantId, $centreId, $categoryId, $materialName, $priceMinor, $currency, $validFrom, $validUntil]
        );
    }

    public static function currentPrice(int $centreId, int $tenantId, int $categoryId): ?array
    {
        return static::db()->selectOne(
            "SELECT * FROM material_price_lists
             WHERE centre_id=? AND tenant_id=? AND waste_category_id=? AND is_active=1
               AND valid_from <= CURDATE() AND (valid_until IS NULL OR valid_until >= CURDATE())
             ORDER BY valid_from DESC LIMIT 1",
            [$centreId,$tenantId,$categoryId]
        );
    }

    // ── Stock ─────────────────────────────────────────────────────────────────

    public static function stock(int $centreId, int $tenantId): array
    {
        return static::db()->select(
            "SELECT ms.*, wc.name AS category_name, wc.color AS color_hex
             FROM material_stock ms LEFT JOIN waste_categories wc ON wc.id=ms.waste_category_id
             WHERE ms.centre_id=? AND ms.tenant_id=?
             ORDER BY wc.name",
            [$centreId,$tenantId]
        );
    }

    public static function adjustStock(int $centreId, int $tenantId, int $categoryId, float $deltaKg): void
    {
        $material = static::db()->selectOne(
            "SELECT name FROM waste_categories WHERE id=? AND (tenant_id=? OR tenant_id IS NULL) LIMIT 1",
            [$categoryId, $tenantId]
        );
        $materialName = $material['name'] ?? 'material';

        static::db()->statement(
            "INSERT INTO material_stock (tenant_id, centre_id, waste_category_id, material_name, quantity_kg, updated_at)
             VALUES (?,?,?,?,?,NOW())
             ON DUPLICATE KEY UPDATE quantity_kg=quantity_kg+?, material_name=VALUES(material_name), updated_at=NOW()",
            [$tenantId,$centreId,$categoryId,$materialName,$deltaKg,$deltaKg]
        );
    }

    protected static function db(): Database { return Database::getInstance(); }
}
