<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\{BaseModel, Database};

/**
 * ProducerModel — producers table.
 * Producers are companies required to register under EPR regulations.
 */
class ProducerModel extends BaseModel
{
    protected static string $table = 'producers';

    public static function paginateForTenant(int $tenantId, array $filters = [], int $page = 1, int $perPage = 30): array
    {
        $where    = 'p.tenant_id=?';
        $bindings = [$tenantId];
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'active') $where .= ' AND p.is_active=1';
            elseif ($filters['status'] !== 'all') $where .= ' AND p.is_active=0';
        }
        if (!empty($filters['search'])) {
            $where .= ' AND (p.name LIKE ? OR p.tax_id LIKE ?)';
            $s = '%'.$filters['search'].'%'; $bindings = array_merge($bindings, [$s,$s]);
        }
        $total  = (int)static::db()->scalar("SELECT COUNT(*) FROM producers p WHERE {$where}", $bindings);
        $offset = ($page-1)*$perPage;
        $rows   = static::db()->select(
            "SELECT p.*, p.tax_id AS registration_number,
                    CASE WHEN p.is_active=1 THEN 'active' ELSE 'pending' END AS status,
                    NULL AS contact_name, NULL AS address, NULL AS notes,
                    (SELECT COUNT(*) FROM epr_reports er WHERE er.producer_id=p.id AND er.tenant_id=p.tenant_id) AS report_count
             FROM producers p WHERE {$where} ORDER BY name ASC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );
        return ['data'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage,'last_page'=>(int)ceil($total/$perPage)?:1];
    }

    public static function findById(int $id, int $tenantId): ?array
    {
        return static::db()->selectOne("SELECT p.*, p.tax_id AS registration_number,
            CASE WHEN p.is_active=1 THEN 'active' ELSE 'pending' END AS status,
            NULL AS contact_name, NULL AS address, NULL AS notes
            FROM producers p WHERE p.id=? AND p.tenant_id=? LIMIT 1", [$id,$tenantId]);
    }

    public static function createForTenant(int $tenantId, array $data): int
    {
        return static::db()->insert(
            "INSERT INTO producers
                (tenant_id, name, tax_id, contact_email, contact_phone, product_categories, is_active, created_at)
             VALUES (?,?,?,?,?,?,0,NOW())",
            [
                $tenantId, $data['name'], $data['tax_id']??$data['registration_number']??null,
                $data['contact_email']??null, $data['contact_phone']??null,
                self::encodeCategories($data['product_categories']??null),
            ]
        );
    }

    public static function updateForTenant(int $id, int $tenantId, array $data): void
    {
        static::db()->statement(
            "UPDATE producers SET name=?,tax_id=?,contact_email=?,contact_phone=?,product_categories=?,is_active=?
             WHERE id=? AND tenant_id=?",
            [
                $data['name'], $data['tax_id']??$data['registration_number']??null,
                $data['contact_email']??null, $data['contact_phone']??null,
                self::encodeCategories($data['product_categories']??null),
                ($data['status']??'pending') === 'active' ? 1 : 0,
                $id, $tenantId,
            ]
        );
    }

    private static function encodeCategories(mixed $categories): ?string
    {
        if (is_array($categories)) return json_encode($categories, JSON_UNESCAPED_UNICODE);
        $items = array_values(array_filter(array_map('trim', explode(',', (string)$categories))));
        return $items ? json_encode($items, JSON_UNESCAPED_UNICODE) : null;
    }

    protected static function db(): Database { return Database::getInstance(); }
}
