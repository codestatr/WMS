<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, Session};
use App\Models\UserModel;

/**
 * UserService — business logic for user lifecycle.
 *
 * Passwords: Argon2id (config/auth.php).
 * Never returns password_hash to callers.
 */
class UserService
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // ── Create ────────────────────────────────────────────────────────────────

    /**
     * Create a new user.
     *
     * @param array{
     *   tenant_id: int,
     *   name: string,
     *   email?: string|null,
     *   phone?: string|null,
     *   password: string,
     *   role_id: int,
     *   preferred_locale?: string,
     *   status?: string,
     * } $data
     * @return array  Newly created user row (without password_hash)
     */
    public function create(array $data): array
    {
        $hash = $this->hashPassword($data['password']);

        $id = $this->db->insert(
            "INSERT INTO users
                (tenant_id, uuid, name, email, phone, password_hash, role_id, status,
                 preferred_locale, password_changed_at, must_change_password, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, NOW(), NOW())",
            [
                $data['tenant_id'],
                UserModel::generateUuid(),
                trim($data['name']),
                $data['email']  ?? null,
                $data['phone']  ?? null,
                $hash,
                $data['role_id'],
                $data['status'] ?? 'pending',
                $data['preferred_locale'] ?? 'en',
                !empty($data['must_change_password']) ? 1 : 0,
            ]
        );

        return UserModel::withoutHash(
            $this->db->selectOne("SELECT * FROM users WHERE id = ?", [$id])
        );
    }

    // ── Activate ──────────────────────────────────────────────────────────────

    public function activate(int $userId): void
    {
        $this->db->statement(
            "UPDATE users SET status = 'active', email_verified_at = NOW(), updated_at = NOW() WHERE id = ?",
            [$userId]
        );
    }

    public function verifyPhone(int $userId): void
    {
        $this->db->statement(
            "UPDATE users SET phone_verified_at = NOW(), updated_at = NOW() WHERE id = ?",
            [$userId]
        );
    }

    public function activateAfterPhoneVerification(int $userId): void
    {
        $this->db->statement(
            "UPDATE users SET status='active', phone_verified_at=NOW(), updated_at=NOW() WHERE id=?",
            [$userId]
        );
    }

    // ── OTP ───────────────────────────────────────────────────────────────────

    /**
     * Generate and store a numeric OTP.
     * Returns the raw OTP string to pass to the SMS/email adapter.
     * Stored hashed; never logged.
     */
    public function generateOtp(int $userId, string $purpose): string
    {
        $digits = (int) config('auth.otp_digits', 6);
        $otp    = str_pad((string) random_int(0, (10 ** $digits) - 1), $digits, '0', STR_PAD_LEFT);
        $hash   = password_hash($otp, PASSWORD_BCRYPT);
        $ttl    = (int) config('auth.otp_ttl', 600);

        // Reuse two_factor_secret column for temporary OTP storage
        $this->db->statement(
            "UPDATE users SET two_factor_secret = ?, updated_at = NOW() WHERE id = ?",
            [json_encode(['hash' => $hash, 'expires' => time() + $ttl, 'purpose' => $purpose, 'attempts' => 0]), $userId]
        );

        return $otp;
    }

    public function verifyOtp(int $userId, string $otp, string $purpose): bool
    {
        $user = $this->db->selectOne("SELECT two_factor_secret FROM users WHERE id = ? LIMIT 1", [$userId]);
        if (!$user || !$user['two_factor_secret']) {
            return false;
        }

        $data = json_decode($user['two_factor_secret'], true);
        if (!$data || ($data['purpose'] ?? '') !== $purpose) {
            return false;
        }

        if (time() > ($data['expires'] ?? 0)) {
            return false;
        }

        $maxAttempts = (int) config('auth.otp_max_attempts', 5);
        if (($data['attempts'] ?? 0) >= $maxAttempts) {
            return false;
        }

        // Increment attempt count before checking
        $data['attempts']++;
        $this->db->statement(
            "UPDATE users SET two_factor_secret = ? WHERE id = ?",
            [json_encode($data), $userId]
        );

        if (!password_verify($otp, $data['hash'])) {
            return false;
        }

        // OTP consumed — clear it
        $this->db->statement(
            "UPDATE users SET two_factor_secret = NULL, updated_at = NOW() WHERE id = ?",
            [$userId]
        );

        return true;
    }

    // ── Password management ───────────────────────────────────────────────────

    public function changePassword(int $userId, string $newPassword): void
    {
        $hash = $this->hashPassword($newPassword);
        $this->db->statement(
            "UPDATE users SET password_hash = ?, password_changed_at = NOW(),
             must_change_password = 0, updated_at = NOW() WHERE id = ?",
            [$hash, $userId]
        );
    }

    /** Set a one-time temporary password and require the user to replace it. */
    public function resetPassword(int $userId, string $temporaryPassword): void
    {
        $hash = $this->hashPassword($temporaryPassword);
        $this->db->statement(
            "UPDATE users SET password_hash=?, password_changed_at=NOW(), must_change_password=1, updated_at=NOW() WHERE id=?",
            [$hash, $userId]
        );
        UserModel::revokeAllSessions($userId);
    }

    public function verifyPassword(array $user, string $password): bool
    {
        return password_verify($password, $user['password_hash']);
    }

    public function needsRehash(array $user): bool
    {
        $algo    = (int) config('auth.hash_algo', PASSWORD_ARGON2ID);
        $options = (array) config('auth.hash_options', []);
        return password_needs_rehash($user['password_hash'], $algo, $options);
    }

    public function rehash(int $userId, string $plaintext): void
    {
        $this->changePassword($userId, $plaintext);
    }

    // ── Profile update ────────────────────────────────────────────────────────

    public function updateProfile(int $userId, array $data): void
    {
        $allowed = ['name', 'email', 'phone', 'preferred_locale', 'timezone'];
        $update  = array_intersect_key($data, array_flip($allowed));
        $update  = array_filter($update, fn($v) => $v !== null);

        if (empty($update)) {
            return;
        }

        $set      = implode(', ', array_map(fn($k) => "`{$k}` = ?", array_keys($update)));
        $bindings = array_merge(array_values($update), [$userId]);

        $this->db->statement(
            "UPDATE users SET {$set}, updated_at = NOW() WHERE id = ?",
            $bindings
        );
    }

    // ── Login audit ───────────────────────────────────────────────────────────

    public function recordLoginAttempt(int $tenantId, string $identifier, string $type, bool $success, string $ip): void
    {
        $this->db->insert(
            "INSERT INTO login_attempts (tenant_id, identifier, type, success, ip_address, attempted_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$tenantId, $identifier, $type, $success ? 1 : 0, $ip]
        );
    }

    public function recentFailedAttempts(string $identifier, int $windowSeconds): int
    {
        return (int) $this->db->scalar(
            "SELECT COUNT(*) FROM login_attempts
             WHERE identifier = ? AND success = 0
               AND attempted_at > DATE_SUB(NOW(), INTERVAL ? SECOND)",
            [$identifier, $windowSeconds]
        );
    }

    public function recordLastLogin(int $userId, string $ip): void
    {
        $this->db->statement(
            "UPDATE users SET last_login_at = NOW(), last_login_ip = ?, updated_at = NOW() WHERE id = ?",
            [$ip, $userId]
        );
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function hashPassword(string $password): string
    {
        $algo    = config('auth.hash_algo', PASSWORD_ARGON2ID);
        $options = config('auth.hash_options', ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 2]);
        return password_hash($password, $algo, $options);
    }
}
