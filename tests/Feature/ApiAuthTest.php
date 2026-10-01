<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controllers\Admin\ApiTokenController;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('feature')]
class ApiAuthTest extends TestCase
{
    private int $tenantId;
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        try { $this->db(); } catch (\Throwable) { $this->markTestSkipped('DB unavailable'); }

        $this->tenantId = $this->createTenant('API Auth Test');
        $roleId         = $this->createRole($this->tenantId, 'api_test_role');
        $this->userId   = $this->createUser($this->tenantId, $roleId);
    }

    public function test_token_hash_stored_not_raw(): void
    {
        $raw  = 'wms_' . bin2hex(random_bytes(32));
        $hash = hash('sha256', $raw);

        $this->db()->insert(
            "INSERT INTO api_tokens (tenant_id, user_id, name, token_hash, scopes, created_at)
             VALUES (?,?,?,?,?,NOW())",
            [$this->tenantId, $this->userId, 'Test Token', $hash, json_encode(['customers:read'])]
        );

        // Hash must be found
        $row = $this->db()->selectOne("SELECT * FROM api_tokens WHERE token_hash=? LIMIT 1", [$hash]);
        $this->assertNotNull($row);

        // Raw token must NOT be findable
        $notFound = $this->db()->selectOne("SELECT * FROM api_tokens WHERE token_hash=? LIMIT 1", [$raw]);
        $this->assertNull($notFound);
    }

    public function test_expired_token_query_excluded(): void
    {
        $raw  = 'wms_expired_' . bin2hex(random_bytes(16));
        $hash = hash('sha256', $raw);

        $this->db()->insert(
            "INSERT INTO api_tokens (tenant_id, user_id, name, token_hash, scopes, expires_at, created_at)
             VALUES (?,?,?,?,?,DATE_SUB(NOW(), INTERVAL 1 HOUR),NOW())",
            [$this->tenantId, $this->userId, 'Expired Token', $hash, json_encode(['admin:full'])]
        );

        // Simulate ApiAuthMiddleware query
        $row = $this->db()->selectOne(
            "SELECT * FROM api_tokens WHERE token_hash=?
             AND (expires_at IS NULL OR expires_at > NOW()) AND revoked_at IS NULL LIMIT 1",
            [$hash]
        );
        $this->assertNull($row, 'Expired token should not be returned by auth query');
    }

    public function test_revoked_token_excluded(): void
    {
        $raw  = 'wms_revoked_' . bin2hex(random_bytes(16));
        $hash = hash('sha256', $raw);

        $this->db()->insert(
            "INSERT INTO api_tokens (tenant_id, user_id, name, token_hash, scopes, revoked_at, created_at)
             VALUES (?,?,?,?,?,NOW(),NOW())",
            [$this->tenantId, $this->userId, 'Revoked Token', $hash, json_encode(['admin:full'])]
        );

        $row = $this->db()->selectOne(
            "SELECT * FROM api_tokens WHERE token_hash=?
             AND (expires_at IS NULL OR expires_at > NOW()) AND revoked_at IS NULL LIMIT 1",
            [$hash]
        );
        $this->assertNull($row, 'Revoked token should not be returned');
    }

    public function test_active_token_with_valid_scope_found(): void
    {
        $raw  = 'wms_active_' . bin2hex(random_bytes(16));
        $hash = hash('sha256', $raw);

        $this->db()->insert(
            "INSERT INTO api_tokens (tenant_id, user_id, name, token_hash, scopes, created_at)
             VALUES (?,?,?,?,?,NOW())",
            [$this->tenantId, $this->userId, 'Active Token', $hash, json_encode(['customers:read', 'invoices:read'])]
        );

        $row = $this->db()->selectOne(
            "SELECT * FROM api_tokens WHERE token_hash=?
             AND (expires_at IS NULL OR expires_at > NOW()) AND revoked_at IS NULL LIMIT 1",
            [$hash]
        );

        $this->assertNotNull($row);
        $scopes = json_decode($row['scopes'], true);
        $this->assertContains('customers:read', $scopes);
    }

    public function test_all_defined_scopes_are_strings(): void
    {
        foreach (ApiTokenController::SCOPES as $slug => $desc) {
            $this->assertIsString($slug, "Scope key should be string: {$slug}");
            $this->assertIsString($desc, "Scope description should be string for: {$slug}");
            $this->assertStringContainsString(':', $slug, "Scope should be namespaced with colon: {$slug}");
        }
    }

    protected function tearDown(): void
    {
        try {
            $this->db()->statement("DELETE FROM api_tokens WHERE tenant_id=?", [$this->tenantId]);
            $this->db()->statement("DELETE FROM users WHERE tenant_id=?",      [$this->tenantId]);
            $this->db()->statement("DELETE FROM roles WHERE tenant_id=?",      [$this->tenantId]);
            $this->db()->statement("DELETE FROM tenants WHERE id=?",           [$this->tenantId]);
        } catch (\Throwable) {}
        parent::tearDown();
    }
}
