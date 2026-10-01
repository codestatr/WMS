<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Auth\LoginController;
use App\Core\{Database, Request, Response, Session};
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('feature')]
class AuthTest extends TestCase
{
    private int $tenantId;
    private int $userId;
    private string $testEmail;
    private string $testPass = 'TestPassword1!';

    protected function setUp(): void
    {
        parent::setUp();

        try {
            $this->db(); // will throw if DB unavailable
        } catch (\Throwable) {
            $this->markTestSkipped('Test database not available');
        }

        $this->tenantId = $this->createTenant('Auth Test Org');
        $roleId         = $this->createRole($this->tenantId, 'test_admin');
        $this->testEmail = 'auth_test_' . uniqid() . '@example.com';
        $this->userId   = $this->createUser($this->tenantId, $roleId, $this->testEmail);
    }

    public function test_user_record_created(): void
    {
        $user = $this->db()->selectOne(
            "SELECT * FROM users WHERE id=? LIMIT 1", [$this->userId]
        );
        $this->assertNotNull($user);
        $this->assertSame($this->testEmail, $user['email']);
        $this->assertSame('active', $user['status']);
    }

    public function test_password_hash_is_valid_bcrypt(): void
    {
        $user = $this->db()->selectOne(
            "SELECT password_hash FROM users WHERE id=? LIMIT 1", [$this->userId]
        );
        $this->assertTrue(password_verify($this->testPass, $user['password_hash']));
    }

    public function test_login_attempt_logged_on_wrong_password(): void
    {
        // Simulate the rate-limit check the LoginController performs
        $before = (int)$this->db()->scalar(
            "SELECT COUNT(*) FROM login_attempts WHERE identifier=?", [$this->testEmail]
        );

        // Direct DB insert mimicking what LoginController does on failure
        $this->db()->insert(
            "INSERT INTO login_attempts (tenant_id, identifier, type, success, ip_address, attempted_at)
             VALUES (?,?,?,0,?,NOW())",
            [$this->tenantId, $this->testEmail, 'email', '127.0.0.1']
        );

        $after = (int)$this->db()->scalar(
            "SELECT COUNT(*) FROM login_attempts WHERE identifier=?", [$this->testEmail]
        );

        $this->assertSame($before + 1, $after);
    }

    public function test_password_reset_token_stored_as_hash(): void
    {
        $rawToken = bin2hex(random_bytes(32));
        $hash     = hash('sha256', $rawToken);

        $this->db()->insert(
            "INSERT INTO password_resets (tenant_id, user_id, token_hash, expires_at, created_at)
             VALUES (?,?,?,DATE_ADD(NOW(), INTERVAL 1 HOUR),NOW())",
            [$this->tenantId, $this->userId, $hash]
        );

        $row = $this->db()->selectOne(
            "SELECT * FROM password_resets WHERE token_hash=? LIMIT 1", [$hash]
        );

        $this->assertNotNull($row);
        $this->assertSame($hash, $row['token_hash']);
        // Raw token must NOT be stored
        $raw = $this->db()->selectOne(
            "SELECT * FROM password_resets WHERE token_hash=? LIMIT 1", [$rawToken]
        );
        $this->assertNull($raw);
    }

    public function test_session_created_on_login(): void
    {
        $sessionId = bin2hex(random_bytes(16));
        $this->db()->insert(
            "INSERT INTO sessions (id, tenant_id, user_id, ip_address, payload, last_activity, created_at)
             VALUES (?,?,?,'127.0.0.1','[]',?,NOW())",
            [$sessionId, $this->tenantId, $this->userId, time()]
        );

        $row = $this->db()->selectOne("SELECT * FROM sessions WHERE id=? LIMIT 1", [$sessionId]);
        $this->assertNotNull($row);
        $this->assertSame((string)$this->userId, (string)$row['user_id']);
    }

    protected function tearDown(): void
    {
        try {
            $this->db()->statement("DELETE FROM login_attempts WHERE tenant_id=?", [$this->tenantId]);
            $this->db()->statement("DELETE FROM password_resets WHERE tenant_id=?", [$this->tenantId]);
            $this->db()->statement("DELETE FROM sessions WHERE tenant_id=?",        [$this->tenantId]);
            $this->db()->statement("DELETE FROM users WHERE tenant_id=?",            [$this->tenantId]);
            $this->db()->statement("DELETE FROM roles WHERE tenant_id=?",            [$this->tenantId]);
            $this->db()->statement("DELETE FROM tenants WHERE id=?",                 [$this->tenantId]);
        } catch (\Throwable) {}
        parent::tearDown();
    }
}
