<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Seeds the default platform tenant and Super Admin user.
 *
 * Credentials are read from environment variables so they are never
 * hard-coded in source.  Required env vars:
 *   SEED_ADMIN_EMAIL     (required)
 *   SEED_ADMIN_PASSWORD  (required, min 10 chars)
 *   SEED_ADMIN_NAME      (optional, default "Super Admin")
 *   SEED_TENANT_NAME     (optional, default "Platform")
 *
 * Run only once. Subsequent runs are no-ops (upsert on email).
 */
class SuperAdminSeeder extends BaseSeeder
{
    public function run(): void
    {
        $email    = env('SEED_ADMIN_EMAIL');
        $password = env('SEED_ADMIN_PASSWORD');
        $name     = env('SEED_ADMIN_NAME', 'Super Admin');
        $tenantName = env('SEED_TENANT_NAME', 'Platform');

        if (!$email || !$password) {
            echo "    \033[33m⚠ SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD not set; skipping SuperAdminSeeder.\033[0m\n";
            echo "    Set them in .env or export them before running: php bin/seed.php SuperAdminSeeder\n";
            return;
        }

        if (strlen($password) < 10) {
            echo "    \033[31m✗ SEED_ADMIN_PASSWORD must be at least 10 characters.\033[0m\n";
            return;
        }

        // ── Create / resolve platform tenant ─────────────────────────────
        $tenant = $this->db->selectOne(
            "SELECT * FROM tenants WHERE slug = 'platform' AND deleted_at IS NULL LIMIT 1",
            []
        );

        if (!$tenant) {
            $uuid     = $this->generateUuid();
            $tenantId = $this->db->insert(
                "INSERT INTO tenants
                    (uuid, name, slug, type, country, status, default_locale, timezone, currency_code,
                     invoice_prefix, invoice_next_seq)
                 VALUES (?, ?, 'platform', 'platform', 'KE', 'active', 'en', 'UTC', 'KES', 'INV', 1)",
                [$uuid, $tenantName]
            );
            $this->info("Created platform tenant (id={$tenantId}).");
        } else {
            $tenantId = (int) $tenant['id'];
            $this->info("Platform tenant already exists (id={$tenantId}).");
        }

        // ── Resolve super_admin role ──────────────────────────────────────
        $role = $this->db->selectOne(
            "SELECT id FROM roles WHERE slug = 'super_admin' AND tenant_id IS NULL LIMIT 1",
            []
        );

        if (!$role) {
            echo "    \033[31m✗ super_admin role not found. Run RolesSeeder first.\033[0m\n";
            return;
        }

        $roleId = (int) $role['id'];

        // ── Create / update Super Admin user ─────────────────────────────
        $existing = $this->db->selectOne(
            "SELECT id FROM users WHERE tenant_id = ? AND email = ? AND deleted_at IS NULL LIMIT 1",
            [$tenantId, $email]
        );

        $hash = password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost'   => 4,
            'threads'     => 2,
        ]);

        if ($existing) {
            $this->db->statement(
                "UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?",
                [$hash, $existing['id']]
            );
            $this->info("Updated Super Admin password (id={$existing['id']}).");
        } else {
            $uuid   = $this->generateUuid();
            $userId = $this->db->insert(
                "INSERT INTO users
                    (tenant_id, uuid, name, email, password_hash, role_id, status,
                     email_verified_at, preferred_locale, password_changed_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'active', NOW(), 'en', NOW())",
                [$tenantId, $uuid, $name, $email, $hash, $roleId]
            );
            $this->info("Created Super Admin user (id={$userId}, email={$email}).");
        }
    }

    private function generateUuid(): string
    {
        $data    = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
