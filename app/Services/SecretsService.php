<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * SecretsService
 *
 * Stores per-tenant sensitive credentials (payment keys, SMS tokens, etc.)
 * encrypted at rest using libsodium's authenticated symmetric encryption
 * (sodium_crypto_secretbox / XSalsa20-Poly1305).
 *
 * Key management:
 *  - The master key lives ONLY in .env (SECRETS_KEY) as a 64-char hex string.
 *  - It is never stored in the database, never logged, and never returned
 *    from any API endpoint.
 *  - Key rotation: generate a new SECRETS_KEY, call rotateAll(), then update .env.
 *
 * Storage:
 *  - Table: tenant_secrets (tenant_id, key, ciphertext, nonce)
 *  - ciphertext and nonce are base64-encoded.
 *  - Each encrypt call uses a fresh random nonce.
 *
 * NEVER log the plaintext of any secret.  This class redacts values in
 * all thrown exceptions.
 */
class SecretsService
{
    private Database $db;
    private string   $masterKey;  // raw 32-byte binary key

    public function __construct(Database $db, string $masterKeyHex)
    {
        if (!extension_loaded('sodium')) {
            throw new \RuntimeException(
                'ext-sodium is required for SecretsService. Install it: apt install php-sodium or check phpinfo().'
            );
        }

        if (strlen($masterKeyHex) !== 64 || !ctype_xdigit($masterKeyHex)) {
            throw new \InvalidArgumentException(
                'SECRETS_KEY must be a 64-character hex string (32 bytes). '
                . 'Generate one: php -r "echo bin2hex(sodium_crypto_secretbox_keygen());"'
            );
        }

        $this->db        = $db;
        $this->masterKey = hex2bin($masterKeyHex);
    }

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Store or update an encrypted secret for a tenant.
     *
     * @param int    $tenantId
     * @param string $key       Logical name, e.g. 'mpesa_consumer_secret'
     * @param string $plaintext The raw secret value (never logged)
     */
    public function put(int $tenantId, string $key, string $plaintext): void
    {
        [$ciphertext, $nonce] = $this->encrypt($plaintext);

        $this->db->statement(
            "INSERT INTO tenant_secrets (tenant_id, `key`, ciphertext, nonce, created_at, updated_at)
             VALUES (?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
               ciphertext = VALUES(ciphertext),
               nonce      = VALUES(nonce),
               rotated_at = NOW(),
               updated_at = NOW()",
            [$tenantId, $key, $ciphertext, $nonce]
        );
    }

    /**
     * Retrieve and decrypt a secret.
     *
     * @return string|null  Plaintext value, or null if the key does not exist.
     * @throws \RuntimeException  If decryption fails (tampered ciphertext).
     */
    public function get(int $tenantId, string $key): ?string
    {
        $row = $this->db->selectOne(
            "SELECT ciphertext, nonce FROM tenant_secrets WHERE tenant_id = ? AND `key` = ? LIMIT 1",
            [$tenantId, $key]
        );

        if ($row === null) {
            return null;
        }

        return $this->decrypt($row['ciphertext'], $row['nonce']);
    }

    /**
     * Check if a secret key exists for a tenant (without decrypting it).
     */
    public function has(int $tenantId, string $key): bool
    {
        $count = $this->db->scalar(
            "SELECT COUNT(*) FROM tenant_secrets WHERE tenant_id = ? AND `key` = ? LIMIT 1",
            [$tenantId, $key]
        );
        return (int) $count > 0;
    }

    /**
     * Delete a secret.
     */
    public function forget(int $tenantId, string $key): void
    {
        $this->db->statement(
            "DELETE FROM tenant_secrets WHERE tenant_id = ? AND `key` = ?",
            [$tenantId, $key]
        );
    }

    /**
     * List the logical names (keys) stored for a tenant — NOT the values.
     *
     * @return string[]
     */
    public function keys(int $tenantId): array
    {
        return $this->db->pluck(
            "SELECT `key` FROM tenant_secrets WHERE tenant_id = ? ORDER BY `key` ASC",
            [$tenantId]
        );
    }

    /**
     * Re-encrypt all secrets for a tenant with the current master key.
     *
     * Used after key rotation: supply the OLD key to decrypt, then
     * re-encrypt with the new (current) key already loaded in this instance.
     *
     * @param int    $tenantId
     * @param string $oldKeyHex  The previous SECRETS_KEY (hex)
     */
    public function rotateForTenant(int $tenantId, string $oldKeyHex): void
    {
        $oldKey = hex2bin($oldKeyHex);
        $rows   = $this->db->select(
            "SELECT `key`, ciphertext, nonce FROM tenant_secrets WHERE tenant_id = ?",
            [$tenantId]
        );

        foreach ($rows as $row) {
            $plaintext = $this->decryptWithKey($row['ciphertext'], $row['nonce'], $oldKey);
            $this->put($tenantId, $row['key'], $plaintext);
        }
    }

    /**
     * Re-encrypt ALL secrets across ALL tenants.
     * Run this in a maintenance window after updating SECRETS_KEY in .env.
     *
     * @param string $oldKeyHex  The previous SECRETS_KEY
     */
    public function rotateAll(string $oldKeyHex): int
    {
        $tenantIds = $this->db->pluck(
            "SELECT DISTINCT tenant_id FROM tenant_secrets ORDER BY tenant_id",
            []
        );

        foreach ($tenantIds as $tenantId) {
            $this->rotateForTenant((int) $tenantId, $oldKeyHex);
        }

        return count($tenantIds);
    }

    // ── Encryption helpers ────────────────────────────────────────────────────

    /**
     * Encrypt a plaintext string.
     *
     * @return array{0: string, 1: string}  [base64_ciphertext, base64_nonce]
     */
    private function encrypt(string $plaintext): array
    {
        $nonce      = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $this->masterKey);

        // Wipe the plaintext from memory immediately after use
        sodium_memzero($plaintext);

        return [
            base64_encode($ciphertext),
            base64_encode($nonce),
        ];
    }

    /**
     * Decrypt using the loaded master key.
     */
    private function decrypt(string $cipherB64, string $nonceB64): string
    {
        return $this->decryptWithKey($cipherB64, $nonceB64, $this->masterKey);
    }

    /**
     * Decrypt using an explicit raw binary key (used during rotation).
     */
    private function decryptWithKey(string $cipherB64, string $nonceB64, string $rawKey): string
    {
        $ciphertext = base64_decode($cipherB64, strict: true);
        $nonce      = base64_decode($nonceB64,  strict: true);

        if ($ciphertext === false || $nonce === false) {
            throw new \RuntimeException('SecretsService: Invalid base64 encoding in stored secret. Key may be corrupted.');
        }

        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $rawKey);

        if ($plaintext === false) {
            // Decryption failed — ciphertext is tampered or wrong key.
            // Throw without leaking any value.
            throw new \RuntimeException(
                'SecretsService: Decryption failed. The secret may have been tampered with, '
                . 'or the master key does not match. Check SECRETS_KEY in .env.'
            );
        }

        return $plaintext;
    }

    // ── Key generation helper ─────────────────────────────────────────────────

    /**
     * Generate a new random master key (hex string).
     * Use this to populate SECRETS_KEY in .env.
     *
     * Never call this at runtime — call it once from the CLI and store the result.
     */
    public static function generateKey(): string
    {
        return bin2hex(sodium_crypto_secretbox_keygen());
    }

    // ── Destructor — wipe master key from memory ──────────────────────────────

    public function __destruct()
    {
        if (isset($this->masterKey)) {
            sodium_memzero($this->masterKey);
        }
    }
}
