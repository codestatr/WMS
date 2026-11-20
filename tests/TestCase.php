<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase as BaseTestCase;

/**
 * Base test case for all WMS tests.
 *
 * Provides helpers for:
 *   - Creating in-memory or test-database PDO connections
 *   - Seeding minimal fixture data
 *   - Making pseudo-HTTP requests through the router
 */
abstract class TestCase extends BaseTestCase
{
    protected static ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Core\Database::resetInstance();
    }

    protected function tearDown(): void
    {
        \App\Core\Database::resetInstance();
        parent::tearDown();
    }

    // ── Database helpers ──────────────────────────────────────────────────────

    /**
     * Get or create a PDO connection to the test database.
     * Falls back to SQLite in-memory when MySQL is unavailable.
     */
    protected static function pdo(): \PDO
    {
        if (static::$pdo) return static::$pdo;

        $host = env('DB_HOST', '127.0.0.1');
        $name = env('DB_NAME', 'wms_test');
        $user = env('DB_USER', 'root');
        $pass = env('DB_PASS', '');

        try {
            static::$pdo = new \PDO(
                "mysql:host={$host};dbname={$name};charset=utf8mb4",
                $user, $pass,
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
            );
        } catch (\Throwable) {
            // Fallback to SQLite
            static::$pdo = new \PDO('sqlite::memory:');
            static::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        }

        return static::$pdo;
    }

    protected function db(): \App\Core\Database
    {
        return \App\Core\Database::getInstance();
    }

    // ── Fixture helpers ───────────────────────────────────────────────────────

    protected function createTenant(string $name = 'Test Org', string $country = 'KE'): int
    {
        $uuid = $this->uuid();
        $slug = 'test-' . uniqid();
        $this->db()->insert(
            "INSERT INTO tenants (uuid,name,slug,type,country,status,plan,currency_code,created_at,updated_at)
             VALUES (?,?,?,'operator',?,'active','standard','KES',NOW(),NOW())",
            [$uuid, $name, $slug, $country]
        );
        return (int)$this->db()->scalar("SELECT id FROM tenants WHERE uuid=? LIMIT 1", [$uuid]);
    }

    protected function createRole(int $tenantId, string $slug = 'admin'): int
    {
        $this->db()->insert(
            "INSERT IGNORE INTO roles (tenant_id,name,slug,is_system,created_at) VALUES (?,?,?,0,NOW())",
            [$tenantId, ucfirst($slug), $slug]
        );
        return (int)$this->db()->scalar("SELECT id FROM roles WHERE tenant_id=? AND slug=? LIMIT 1", [$tenantId, $slug]);
    }

    protected function createUser(int $tenantId, int $roleId, ?string $email = null, string $password = 'TestPassword1!'): int
    {
        $email ??= 'user' . uniqid() . '@test.com';
        $uuid = $this->uuid();
        $this->db()->insert(
            "INSERT INTO users (tenant_id,uuid,name,email,password_hash,role_id,status,created_at,updated_at)
             VALUES (?,?,?,?,?,?,'active',NOW(),NOW())",
            [$tenantId, $uuid, 'Test User', $email, password_hash($password, PASSWORD_BCRYPT), $roleId]
        );
        return (int)$this->db()->scalar("SELECT id FROM users WHERE uuid=? LIMIT 1", [$uuid]);
    }

    protected function createCustomer(int $tenantId, ?string $phone = null): int
    {
        $phone ??= '+2547' . rand(10000000, 99999999);
        $uuid = $this->uuid();
        $this->db()->insert(
            "INSERT INTO customers (tenant_id,uuid,name,phone,status,language,registered_via,source,created_at,updated_at)
             VALUES (?,?,?,?,'active','en','web','manual',NOW(),NOW())",
            [$tenantId, $uuid, 'Test Customer', $phone]
        );
        return (int)$this->db()->scalar("SELECT id FROM customers WHERE uuid=? LIMIT 1", [$uuid]);
    }

    // ── Utilities ─────────────────────────────────────────────────────────────

    protected function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    protected function assertArrayHasKeys(array $keys, array $array, string $msg = ''): void
    {
        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $array, $msg ?: "Missing key: {$key}");
        }
    }
}
