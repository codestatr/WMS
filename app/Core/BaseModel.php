<?php

declare(strict_types=1);

namespace App\Core;

/**
 * BaseModel
 *
 * Lightweight active-record-style base.  Every subclass MUST set $table.
 * Tenant isolation is enforced automatically: every query scopes to the
 * current tenant_id unless the model opts out (Platform Owner queries).
 *
 * Convention:
 *   - Primary key:    `id`
 *   - Tenant column:  `tenant_id`
 *   - Soft deletes:   `deleted_at`  (if $softDelete = true)
 *   - Timestamps:     `created_at`, `updated_at`
 */
abstract class BaseModel
{
    protected static string $table;
    protected static bool   $softDelete    = false;
    protected static bool   $tenantScoped  = true;  // set false for global tables (locales, etc.)
    protected static string $primaryKey    = 'id';

    protected static ?Database   $db      = null;
    protected static ?TenantScope $tenant = null;

    // ── Bootstrap ─────────────────────────────────────────────────────────────

    public static function boot(Database $db, ?TenantScope $tenant = null): void
    {
        static::$db     = $db;
        static::$tenant = $tenant;
    }

    protected static function db(): Database
    {
        if (static::$db === null) {
            static::$db = Database::getInstance();
        }
        return static::$db;
    }

    // ── Current tenant ────────────────────────────────────────────────────────

    protected static function tenantId(): ?int
    {
        return static::$tenant?->id();
    }

    protected static function assertTenant(): int
    {
        $id = static::tenantId();
        if ($id === null) {
            throw new \RuntimeException('No tenant context. Resolve tenant before executing tenant-scoped queries.');
        }
        return $id;
    }

    // ── SELECT helpers ────────────────────────────────────────────────────────

    /**
     * @return list<array<string, mixed>>
     */
    public static function all(array $where = [], string $orderBy = 'id ASC', int $limit = 0, int $offset = 0): array
    {
        [$whereSql, $bindings] = static::buildWhere($where);
        $limitSql = $limit > 0 ? " LIMIT {$limit} OFFSET {$offset}" : '';
        $sql = "SELECT * FROM `" . static::$table . "` WHERE {$whereSql} ORDER BY {$orderBy}{$limitSql}";
        return static::db()->select($sql, $bindings);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        [$whereSql, $bindings] = static::buildWhere([static::$primaryKey => $id]);
        return static::db()->selectOne(
            "SELECT * FROM `" . static::$table . "` WHERE {$whereSql}",
            $bindings
        );
    }

    public static function findOrFail(int $id): array
    {
        $row = static::find($id);
        if ($row === null) {
            throw new \RuntimeException(static::$table . " #{$id} not found.");
        }
        return $row;
    }

    /**
     * @param array<string, mixed> $where
     * @return array<string, mixed>|null
     */
    public static function findBy(array $where): ?array
    {
        [$whereSql, $bindings] = static::buildWhere($where);
        return static::db()->selectOne(
            "SELECT * FROM `" . static::$table . "` WHERE {$whereSql} LIMIT 1",
            $bindings
        );
    }

    /**
     * @param array<string, mixed> $where
     */
    public static function count(array $where = []): int
    {
        [$whereSql, $bindings] = static::buildWhere($where);
        return (int) static::db()->scalar(
            "SELECT COUNT(*) FROM `" . static::$table . "` WHERE {$whereSql}",
            $bindings
        );
    }

    public static function exists(array $where): bool
    {
        return static::count($where) > 0;
    }

    // ── INSERT ────────────────────────────────────────────────────────────────

    /**
     * Insert a row. Automatically adds tenant_id, created_at, updated_at.
     * Returns the new record's ID.
     */
    public static function create(array $data): int
    {
        $data = static::withTimestamps($data, true);

        if (static::$tenantScoped) {
            $data['tenant_id'] = static::assertTenant();
        }

        $columns  = implode('`, `', array_keys($data));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO `" . static::$table . "` (`{$columns}`) VALUES ({$placeholders})";

        return static::db()->insert($sql, array_values($data));
    }

    // ── UPDATE ────────────────────────────────────────────────────────────────

    /**
     * Update rows matching $where. Automatically updates updated_at.
     */
    public static function update(array $data, array $where): int
    {
        $data = static::withTimestamps($data, false);
        unset($data['tenant_id'], $data['created_at']); // never update these

        $setClauses = implode(', ', array_map(fn($k) => "`{$k}` = ?", array_keys($data)));
        [$whereSql, $whereBindings] = static::buildWhere($where);
        $sql = "UPDATE `" . static::$table . "` SET {$setClauses} WHERE {$whereSql}";

        return static::db()->statement($sql, array_merge(array_values($data), $whereBindings));
    }

    // ── DELETE / SOFT DELETE ──────────────────────────────────────────────────

    public static function delete(array $where): int
    {
        if (static::$softDelete) {
            return static::update(['deleted_at' => date('Y-m-d H:i:s')], $where);
        }

        [$whereSql, $bindings] = static::buildWhere($where);
        return static::db()->statement(
            "DELETE FROM `" . static::$table . "` WHERE {$whereSql}",
            $bindings
        );
    }

    public static function restore(array $where): int
    {
        return static::db()->statement(
            "UPDATE `" . static::$table . "` SET deleted_at = NULL WHERE " . static::buildWhereRaw($where),
            static::buildWhereBindings($where)
        );
    }

    // ── Pagination ────────────────────────────────────────────────────────────

    /**
     * @return array{data: list<array>, total: int, page: int, per_page: int, last_page: int}
     */
    public static function paginate(
        array  $where   = [],
        int    $page    = 1,
        int    $perPage = 20,
        string $orderBy = 'id DESC'
    ): array {
        $page    = max(1, $page);
        $offset  = ($page - 1) * $perPage;
        $total   = static::count($where);
        $data    = static::all($where, $orderBy, $perPage, $offset);

        return [
            'data'      => $data,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int) ceil($total / $perPage) ?: 1,
        ];
    }

    // ── WHERE builder (safe parameterised) ────────────────────────────────────

    /**
     * Build WHERE clause from associative array.
     * Automatically scopes to tenant and excludes soft-deleted rows.
     *
     * @param array<string, mixed> $conditions
     * @return array{0: string, 1: list<mixed>}
     */
    protected static function buildWhere(array $conditions): array
    {
        if (static::$tenantScoped) {
            $conditions['tenant_id'] = static::assertTenant();
        }

        if (static::$softDelete && !array_key_exists('deleted_at', $conditions)) {
            $conditions['_deleted_at_null'] = true; // special marker
        }

        $clauses  = [];
        $bindings = [];

        foreach ($conditions as $col => $value) {
            if ($col === '_deleted_at_null') {
                $clauses[] = '`deleted_at` IS NULL';
                continue;
            }

            if ($value === null) {
                $clauses[] = "`{$col}` IS NULL";
            } elseif (is_array($value)) {
                $placeholders = implode(', ', array_fill(0, count($value), '?'));
                $clauses[]    = "`{$col}` IN ({$placeholders})";
                $bindings     = array_merge($bindings, $value);
            } else {
                $clauses[]  = "`{$col}` = ?";
                $bindings[] = $value;
            }
        }

        return [implode(' AND ', $clauses) ?: '1=1', $bindings];
    }

    protected static function buildWhereRaw(array $conditions): string
    {
        return static::buildWhere($conditions)[0];
    }

    protected static function buildWhereBindings(array $conditions): array
    {
        return static::buildWhere($conditions)[1];
    }

    // ── Timestamps ────────────────────────────────────────────────────────────

    private static function withTimestamps(array $data, bool $withCreated): array
    {
        $now = date('Y-m-d H:i:s');
        $data['updated_at'] = $now;
        if ($withCreated && !isset($data['created_at'])) {
            $data['created_at'] = $now;
        }
        return $data;
    }

    // ── UUID helper ───────────────────────────────────────────────────────────

    public static function generateUuid(): string
    {
        $data    = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
