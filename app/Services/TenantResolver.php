<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantScope;

/**
 * TenantResolver
 *
 * Resolution order:
 *  1. Custom domain  (tenants.domain = HTTP_HOST)
 *  2. Subdomain      (subdomain.rootdomain.com → slug = subdomain)
 *  3. Path slug      /{slug}/...
 *  4. Session        (already resolved earlier in session)
 *  5. Default        (single-tenant installs: first active tenant)
 *
 * After resolution, sets the PHP timezone to the tenant's configured timezone.
 */
class TenantResolver
{
    private Database $db;
    private string   $appUrl;
    private string   $rootDomain;

    public function __construct(Database $db, string $appUrl)
    {
        $this->db         = $db;
        $this->appUrl     = rtrim($appUrl, '/');
        $this->rootDomain = parse_url($appUrl, PHP_URL_HOST) ?? 'localhost';
    }

    /**
     * Resolve from an HTTP request context.
     *
     * @param string $host  The HTTP_HOST header value
     * @param string $path  The REQUEST_URI path
     * @param array  $session  Current $_SESSION data (may have 'tenant_id')
     */
    public function resolve(string $host, string $path, array $session = []): ?TenantScope
    {
        // Strip port from host
        $host = strtolower(explode(':', $host)[0]);
        $pathSlug = $this->extractPathSlug($path);

        // 1. Exact domain match
        if ($tenant = $this->findByDomain($host)) {
            return $this->scope($tenant);
        }

        // 2. Subdomain match
        if (str_ends_with($host, '.' . $this->rootDomain)) {
            $subdomain = substr($host, 0, -strlen('.' . $this->rootDomain));
            if ($tenant = $this->findBySlug($subdomain)) {
                return $this->scope($tenant);
            }
        }

        // 3. Path slug
        if ($pathSlug && $tenant = $this->findBySlug($pathSlug)) {
            return $this->scope($tenant);
        }

        // 4. Session
        if (!empty($session['tenant_id'])) {
            if ($tenant = $this->findById((int) $session['tenant_id'])) {
                return $this->scope($tenant);
            }
        }

        // 5. Default (single-tenant or dev)
        if ($tenant = $this->findDefault()) {
            return $this->scope($tenant);
        }

        return null;
    }

    /**
     * Resolve by API token's tenant_id (for API middleware).
     */
    public function resolveForToken(int $tenantId): ?TenantScope
    {
        $tenant = $this->findById($tenantId);
        return $tenant ? $this->scope($tenant) : null;
    }

    // ── Private lookups ───────────────────────────────────────────────────────

    private function findByDomain(string $domain): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM tenants WHERE domain = ? AND status IN ('active','trial') AND deleted_at IS NULL LIMIT 1",
            [$domain]
        );
    }

    private function findBySlug(string $slug): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM tenants WHERE slug = ? AND status IN ('active','trial') AND deleted_at IS NULL LIMIT 1",
            [$slug]
        );
    }

    private function findById(int $id): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM tenants WHERE id = ? AND status IN ('active','trial') AND deleted_at IS NULL LIMIT 1",
            [$id]
        );
    }

    private function findDefault(): ?array
    {
        return $this->db->selectOne(
            "SELECT * FROM tenants WHERE status = 'active' AND deleted_at IS NULL ORDER BY id ASC LIMIT 1",
            []
        );
    }

    private function scope(array $tenant): TenantScope
    {
        $scope = new TenantScope($tenant);
        date_default_timezone_set($scope->timezone());
        return $scope;
    }

    private function extractPathSlug(string $path): ?string
    {
        // Path format: /{slug}/... or /{locale}/{slug}/...
        $parts = array_values(array_filter(explode('/', $path)));
        if (empty($parts)) {
            return null;
        }

        // If first segment looks like a locale code (2-10 chars, letters only), skip it
        if (preg_match('/^[a-z]{2,10}$/i', $parts[0])) {
            return $parts[1] ?? null;
        }

        return $parts[0];
    }
}
