<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Database — PDO wrapper with single-instance pattern.
 *
 * ALL queries use prepared statements.  Direct string interpolation into SQL
 * is explicitly prohibited here — use bindings only.
 */
class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;

    public function __construct(array $config)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'],
            $config['port'],
            $config['database']
        );

        try {
            $this->pdo = new PDO($dsn, $config['username'], $config['password'], $config['options'] ?? []);
        } catch (PDOException $e) {
            // Keep connection details out of the page while preserving the
            // driver error for server-side troubleshooting.
            error_log(sprintf('[WMS] Database connection failed (%s): %s', (string)$e->getCode(), $e->getMessage()));
            throw new \RuntimeException('Database connection failed. Check your .env configuration.');
        }

        self::$instance = $this;
    }

    public static function getInstance(): static
    {
        if (self::$instance === null) {
            $config = [
                'host'     => env('DB_HOST', '127.0.0.1'),
                'port'     => (int) env('DB_PORT', 3306),
                'database' => env('DB_NAME', 'wms'),
                'username' => env('DB_USER', 'root'),
                'password' => env('DB_PASS', ''),
                'options'  => [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ],
            ];

            self::$instance = new static($config);
        }

        return self::$instance;
    }

    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    // ── Query helpers (all use prepared statements) ───────────────────────────

    /**
     * Execute a SELECT and return all rows.
     *
     * @param array<int|string, mixed> $bindings
     * @return array<int, array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        $stmt = $this->execute($sql, $bindings);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Execute a SELECT and return the first row, or null.
     *
     * @param array<int|string, mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $bindings = []): ?array
    {
        $stmt = $this->execute($sql, $bindings);
        $row  = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /**
     * Execute an INSERT, UPDATE, or DELETE.
     * Returns affected row count.
     */
    public function statement(string $sql, array $bindings = []): int
    {
        $stmt = $this->execute($sql, $bindings);
        return $stmt->rowCount();
    }

    /**
     * INSERT a row and return the auto-increment ID.
     */
    public function insert(string $sql, array $bindings = []): int
    {
        $this->execute($sql, $bindings);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Pluck a single column from all rows.
     *
     * @return list<mixed>
     */
    public function pluck(string $sql, array $bindings = []): array
    {
        $stmt = $this->execute($sql, $bindings);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Return a single scalar value (e.g. COUNT, MAX).
     */
    public function scalar(string $sql, array $bindings = []): mixed
    {
        $stmt = $this->execute($sql, $bindings);
        $val  = $stmt->fetchColumn();
        return $val === false ? null : $val;
    }

    // ── Transactions ──────────────────────────────────────────────────────────

    public function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback($this);
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function beginTransaction(): void  { $this->pdo->beginTransaction(); }
    public function commit(): void            { $this->pdo->commit(); }
    public function rollBack(): void          { $this->pdo->rollBack(); }
    public function inTransaction(): bool     { return $this->pdo->inTransaction(); }

    // ── Internal ──────────────────────────────────────────────────────────────

    private function execute(string $sql, array $bindings): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);

        if ($stmt === false) {
            throw new \RuntimeException('Failed to prepare statement: ' . $sql);
        }

        // Bind values with explicit types for security
        foreach ($bindings as $key => $value) {
            $type = match (true) {
                is_int($value)  => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                is_null($value) => PDO::PARAM_NULL,
                default         => PDO::PARAM_STR,
            };
            // Named (:key) or positional (1-indexed)
            $bindKey = is_int($key) ? $key + 1 : $key;
            $stmt->bindValue($bindKey, $value, $type);
        }

        $stmt->execute();
        return $stmt;
    }

    // ── Schema helpers (used by migrations and tests) ─────────────────────────

    public function tableExists(string $table): bool
    {
        $result = $this->scalar(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$table]
        );
        return (int) $result > 0;
    }
}
