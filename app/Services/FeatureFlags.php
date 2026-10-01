<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * FeatureFlags
 *
 * Feature flags are stored in the `feature_flags` table:
 *   - tenant_id IS NULL  → global default
 *   - tenant_id = N      → per-tenant override (takes precedence)
 *
 * Also reads from config/app.php features array for hard-coded defaults.
 *
 * IoT flag is special: when disabled, all IoT routes, menus, and cron
 * jobs must be completely invisible.
 *
 * Usage:
 *   FeatureFlags::enabled('iot_enabled')           // bool
 *   FeatureFlags::enabledFor('iot_enabled', $tenantId)
 */
class FeatureFlags
{
    private Database $db;

    /** @var array<string, bool>  cache["{tenantId?}.{flag}"] */
    private array $cache = [];

    private array $defaults;

    public function __construct(Database $db)
    {
        $this->db       = $db;
        $this->defaults = config('app.features', []);
    }

    /**
     * Check if a flag is enabled for the given (or current) tenant.
     */
    public function enabled(string $flag, ?int $tenantId = null): bool
    {
        $cacheKey = ($tenantId ?? 'global') . '.' . $flag;

        if (!isset($this->cache[$cacheKey])) {
            $this->cache[$cacheKey] = $this->resolve($flag, $tenantId);
        }

        return $this->cache[$cacheKey];
    }

    /**
     * Require a feature flag to be enabled or throw.
     * Used by IoT routes and other optional feature controllers.
     */
    public function require(string $flag, ?int $tenantId = null): void
    {
        if (!$this->enabled($flag, $tenantId)) {
            throw new \App\Core\Exceptions\FeatureDisabledException(
                "Feature [{$flag}] is not enabled."
            );
        }
    }

    /**
     * Set a flag value in the database.
     * Super Admin only — enforced in the controller, not here.
     */
    public function set(string $flag, bool $enabled, ?int $tenantId = null): void
    {
        $this->db->statement(
            "INSERT INTO feature_flags (tenant_id, flag, enabled)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_at = NOW()",
            [$tenantId, $flag, $enabled ? 1 : 0]
        );

        // Invalidate cache
        unset($this->cache[($tenantId ?? 'global') . '.' . $flag]);
    }

    // ── Convenience shortcuts ─────────────────────────────────────────────────

    public function iotEnabled(?int $tenantId = null): bool
    {
        return $this->enabled('iot_enabled', $tenantId);
    }

    public function webPushEnabled(?int $tenantId = null): bool
    {
        return $this->enabled('webpush_enabled', $tenantId);
    }

    public function rewardsEnabled(?int $tenantId = null): bool
    {
        return $this->enabled('rewards_enabled', $tenantId);
    }

    public function eprEnabled(?int $tenantId = null): bool
    {
        return $this->enabled('epr_enabled', $tenantId);
    }

    public function countyModeEnabled(?int $tenantId = null): bool
    {
        return $this->enabled('county_mode', $tenantId);
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    private function resolve(string $flag, ?int $tenantId): bool
    {
        // Try tenant-specific flag first
        if ($tenantId !== null) {
            $row = $this->db->selectOne(
                "SELECT enabled FROM feature_flags WHERE tenant_id = ? AND flag = ? LIMIT 1",
                [$tenantId, $flag]
            );
            if ($row !== null) {
                return boolish($row['enabled'] ?? false, false);
            }
        }

        // Try global DB flag
        $row = $this->db->selectOne(
            "SELECT enabled FROM feature_flags WHERE tenant_id IS NULL AND flag = ? LIMIT 1",
            [$flag]
        );
        if ($row !== null) {
            return boolish($row['enabled'] ?? false, false);
        }

        // Fall back to config defaults
        return boolish($this->defaults[$flag] ?? false, false);
    }
}
