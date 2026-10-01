<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Application, Database, Request, Response};
use App\Services\TenantResolver;

/**
 * ApiAuthMiddleware — validates Bearer token for /api/* routes.
 *
 * Never uses session auth. Each API token is hashed with SHA-256 in DB.
 * Sets request attributes: user, tenant, gate.
 */
class ApiAuthMiddleware implements MiddlewareInterface
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $rawToken = $request->bearerToken();

        if (!$rawToken) {
            return $response->status(401)->json([
                'error'   => 'missing_token',
                'message' => 'Bearer token required.',
            ]);
        }

        $hash = hash('sha256', $rawToken);
        $db   = $this->app->make(Database::class);

        $tokenRow = $db->selectOne(
            "SELECT t.*, u.id AS user_id, u.tenant_id, u.role_id, r.slug AS role_slug,
                    u.status AS user_status, u.preferred_locale
             FROM api_tokens t
             LEFT JOIN users u ON u.id = t.user_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE t.token_hash = ?
               AND (t.expires_at IS NULL OR t.expires_at > NOW())
               AND t.revoked_at IS NULL
             LIMIT 1",
            [$hash]
        );

        if (!$tokenRow) {
            return $response->status(401)->json([
                'error'   => 'invalid_token',
                'message' => 'Invalid or expired API token.',
            ]);
        }

        // Resolve tenant
        $resolver = new TenantResolver($db, $this->app->config('app.url', ''));
        $tenant   = $resolver->resolveForToken((int) $tokenRow['tenant_id']);

        if (!$tenant) {
            return $response->status(401)->json([
                'error'   => 'tenant_inactive',
                'message' => 'Tenant is inactive.',
            ]);
        }

        $request->set('tenant', $tenant);
        $request->set('api_token', $tokenRow);

        if ($tokenRow['user_id']) {
            $user = $db->selectOne("SELECT * FROM users WHERE id = ? LIMIT 1", [$tokenRow['user_id']]);
            if ($user && $user['status'] === 'active') {
                $user['role_slug'] = $tokenRow['role_slug'];
                $request->set('user', $user);
            }
        }

        // Update last used timestamp (non-blocking; ignore failure)
        try {
            $db->statement("UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?", [$tokenRow['id']]);
        } catch (\Throwable) {}

        return $next($request, $response);
    }
}
