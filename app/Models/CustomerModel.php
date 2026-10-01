<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * CustomerModel — wraps the `customers` table.
 * Tenant-scoped and soft-deletable.
 */
class CustomerModel extends BaseModel
{
    protected static string $table     = 'customers';
    protected static bool $softDelete  = true;

    // ── Search / listing ──────────────────────────────────────────────────────

    /**
     * Full paginated list with optional search and filters.
     *
     * @return array{data: list<array>, total: int, page: int, per_page: int, last_page: int}
     */
    public static function search(
        int    $tenantId,
        string $query    = '',
        array  $filters  = [],
        int    $page     = 1,
        int    $perPage  = 25,
        string $orderBy  = 'c.name ASC'
    ): array {
        $where    = ['c.tenant_id = ?' => $tenantId, 'c.deleted_at IS NULL' => null];
        $bindings = [$tenantId];

        if ($query !== '') {
            // Diacritic-insensitive search across name, phone, email, tax_id
            $q = '%' . $query . '%';
            $where[] = '(c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.tax_id LIKE ?)';
            array_push($bindings, $q, $q, $q, $q);
        }

        if (!empty($filters['type'])) {
            $where[]    = 'c.type = ?';
            $bindings[] = $filters['type'];
        }

        if (!empty($filters['status'])) {
            $where[]    = 'c.status = ?';
            $bindings[] = $filters['status'];
        }

        // Build WHERE clause from collected conditions
        $whereParts = [];
        foreach ($where as $k => $v) {
            if ($v === null) {
                $whereParts[] = $k;
            } else {
                $whereParts[] = is_int($k) ? $k : "({$k})";
            }
        }
        $whereSql = implode(' AND ', $whereParts);

        $countSql = "SELECT COUNT(*) FROM customers c WHERE {$whereSql}";
        $total    = (int) static::db()->scalar($countSql, $bindings);

        $offset = ($page - 1) * $perPage;
        $sql    = "SELECT c.*, u.name AS user_name
                   FROM customers c
                   LEFT JOIN users u ON u.id = c.user_id
                   WHERE {$whereSql}
                   ORDER BY {$orderBy}
                   LIMIT ? OFFSET ?";

        $data = static::db()->select($sql, array_merge($bindings, [$perPage, $offset]));

        return [
            'data'      => $data,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int) ceil($total / $perPage) ?: 1,
        ];
    }

    /**
     * Find by phone number (E.164 normalised).
     */
    public static function findByPhone(string $phone, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT * FROM customers WHERE tenant_id = ? AND phone = ? AND deleted_at IS NULL LIMIT 1",
            [$tenantId, $phone]
        );
    }

    /**
     * Find by Plus Code.
     */
    public static function findByPlusCode(string $plusCode, int $tenantId): array
    {
        return static::db()->select(
            "SELECT c.* FROM customers c
             JOIN service_locations sl ON sl.customer_id = c.id
             WHERE c.tenant_id = ? AND sl.plus_code = ? AND c.deleted_at IS NULL",
            [$tenantId, strtoupper($plusCode)]
        );
    }

    /**
     * Customers with their active subscription count — for list view.
     */
    public static function withSubscriptionCount(array $customers): array
    {
        if (empty($customers)) return [];

        $ids  = array_column($customers, 'id');
        $phs  = implode(',', array_fill(0, count($ids), '?'));
        $rows = static::db()->select(
            "SELECT customer_id, COUNT(*) AS sub_count
             FROM subscriptions
             WHERE customer_id IN ({$phs}) AND status = 'active' AND deleted_at IS NULL
             GROUP BY customer_id",
            $ids
        );

        $counts = array_column($rows, 'sub_count', 'customer_id');

        return array_map(fn($c) => array_merge($c, [
            'active_subscriptions' => (int) ($counts[$c['id']] ?? 0),
        ]), $customers);
    }

    // ── CSV helpers ────────────────────────────────────────────────────────────

    /**
     * Export all customers as CSV rows (generator for memory efficiency).
     *
     * @return \Generator<array>
     */
    public static function exportCsv(int $tenantId): \Generator
    {
        yield ['id', 'name', 'type', 'email', 'phone', 'status', 'language', 'registered_via', 'created_at'];

        $offset = 0;
        $batch  = 500;

        while (true) {
            $rows = static::db()->select(
                "SELECT id, name, type, email, phone, status, language, registered_via, created_at
                 FROM customers
                 WHERE tenant_id = ? AND deleted_at IS NULL
                 ORDER BY id
                 LIMIT ? OFFSET ?",
                [$tenantId, $batch, $offset]
            );

            if (empty($rows)) break;

            foreach ($rows as $row) {
                yield $row;
            }

            if (count($rows) < $batch) break;
            $offset += $batch;
        }
    }

    /**
     * Parse a CSV import row into a normalised data array.
     * Returns null with errors if the row is invalid.
     *
     * @return array{data: array|null, errors: string[]}
     */
    public static function parseCsvRow(array $row, int $tenantId): array
    {
        $errors = [];
        $row    = array_map('trim', $row);

        $name  = $row['name']  ?? $row[0] ?? '';
        $phone = $row['phone'] ?? $row[2] ?? '';
        $email = $row['email'] ?? $row[1] ?? '';
        $type  = strtolower($row['type'] ?? $row[3] ?? 'household');

        if (empty($name)) {
            $errors[] = 'Name is required.';
        }

        if (empty($phone) && empty($email)) {
            $errors[] = 'Either phone or email is required.';
        }

        if (!in_array($type, ['household', 'business', 'institution'], true)) {
            $type = 'household';
        }

        if (!empty($errors)) {
            return ['data' => null, 'errors' => $errors];
        }

        return [
            'data' => [
                'name'   => $name,
                'email'  => $email ?: null,
                'phone'  => $phone ?: null,
                'type'   => $type,
                'status' => 'pending',
                'source' => 'import',
            ],
            'errors' => [],
        ];
    }
}
