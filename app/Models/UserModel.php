<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\BaseModel;

/**
 * UserModel
 *
 * Wraps the `users` table. Tenant-scoped by default.
 * Never returns password_hash in public-facing arrays — use withoutHash().
 */
class UserModel extends BaseModel
{
    protected static string $table      = 'users';
    protected static bool   $softDelete = true;

    // ── Finders ───────────────────────────────────────────────────────────────

    public static function findByEmail(string $email, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT u.*, r.slug AS role_slug FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.tenant_id = ? AND u.email = ? AND u.deleted_at IS NULL LIMIT 1",
            [$tenantId, $email]
        );
    }

    public static function findByPhone(string $phone, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT u.*, r.slug AS role_slug FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.tenant_id = ? AND u.phone = ? AND u.deleted_at IS NULL LIMIT 1",
            [$tenantId, $phone]
        );
    }

    /** Find by email OR phone — used at login. */
    public static function findByIdentifier(string $identifier, int $tenantId): ?array
    {
        return static::db()->selectOne(
            "SELECT u.*, r.slug AS role_slug FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.tenant_id = ?
               AND (u.email = ? OR u.phone = ?)
               AND u.deleted_at IS NULL
             LIMIT 1",
            [$tenantId, $identifier, $identifier]
        );
    }

    public static function findByUuid(string $uuid): ?array
    {
        return static::db()->selectOne(
            "SELECT u.*, r.slug AS role_slug FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.uuid = ? AND u.deleted_at IS NULL LIMIT 1",
            [$uuid]
        );
    }

    /** Return user row without the password_hash field. */
    public static function withoutHash(array $user): array
    {
        unset($user['password_hash'], $user['two_factor_secret']);
        return $user;
    }

    // ── Active sessions ───────────────────────────────────────────────────────

    public static function activeSessions(int $userId): array
    {
        return static::db()->select(
            "SELECT id, ip_address, user_agent, last_activity, created_at
             FROM sessions WHERE user_id = ? ORDER BY last_activity DESC",
            [$userId]
        );
    }

    public static function revokeSession(string $sessionId, int $userId): void
    {
        static::db()->statement(
            "DELETE FROM sessions WHERE id = ? AND user_id = ?",
            [$sessionId, $userId]
        );
    }

    public static function revokeAllSessions(int $userId, string $exceptSessionId = ''): void
    {
        if ($exceptSessionId) {
            static::db()->statement(
                "DELETE FROM sessions WHERE user_id = ? AND id != ?",
                [$userId, $exceptSessionId]
            );
        } else {
            static::db()->statement("DELETE FROM sessions WHERE user_id = ?", [$userId]);
        }
    }

    // ── Password reset tokens ─────────────────────────────────────────────────

    public static function createResetToken(int $tenantId, int $userId): string
    {
        $raw   = bin2hex(random_bytes(32));
        $hash  = hash('sha256', $raw);
        $expiry = date('Y-m-d H:i:s', time() + (int) config('auth.reset_token_ttl', 3600));

        // Invalidate any existing tokens for this user
        static::db()->statement(
            "DELETE FROM password_resets WHERE tenant_id = ? AND user_id = ?",
            [$tenantId, $userId]
        );

        static::db()->insert(
            "INSERT INTO password_resets (tenant_id, user_id, token_hash, expires_at) VALUES (?, ?, ?, ?)",
            [$tenantId, $userId, $hash, $expiry]
        );

        return $raw;   // returned to the caller to embed in the email link
    }

    public static function findValidResetToken(string $rawToken, int $tenantId): ?array
    {
        $hash = hash('sha256', $rawToken);
        return static::db()->selectOne(
            "SELECT pr.*, u.email, u.name FROM password_resets pr
             JOIN users u ON u.id = pr.user_id
             WHERE pr.tenant_id = ? AND pr.token_hash = ?
               AND pr.used = 0 AND pr.expires_at > NOW()
             LIMIT 1",
            [$tenantId, $hash]
        );
    }

    public static function consumeResetToken(int $resetId): void
    {
        static::db()->statement(
            "UPDATE password_resets SET used = 1 WHERE id = ?",
            [$resetId]
        );
    }
}
