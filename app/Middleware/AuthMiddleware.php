<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Application, Database, Request, Response, Session};

/**
 * AuthMiddleware — ensures the request has a valid authenticated user.
 * Loads the user row and makes it available via request->get('user').
 */
class AuthMiddleware implements MiddlewareInterface
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $userId = Session::userId();

        if (!$userId) {
            return $this->unauthenticated($request, $response);
        }

        $db   = $this->app->make(Database::class);
        $user = $db->selectOne(
            "SELECT u.*, r.slug AS role_slug
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.deleted_at IS NULL LIMIT 1",
            [$userId]
        );

        if (!$user || $user['status'] !== 'active') {
            Session::invalidate();
            return $this->unauthenticated($request, $response);
        }

        // Tenant check — user must belong to the resolved tenant
        $tenant = $request->get('tenant');
        if ($tenant && (int) $user['tenant_id'] !== $tenant->id()) {
            // Super roles may cross tenants; regular users may not
            $superRoles = $this->app->config('auth.super_roles', ['platform_owner', 'super_admin']);
            if (!in_array($user['role_slug'], $superRoles, true)) {
                Session::invalidate();
                return $this->unauthenticated($request, $response);
            }
        }

        if (!empty($user['must_change_password'])
            && !in_array($request->path(), ['/password/change', '/logout'], true)) {
            if ($request->expectsJson()) {
                return $response->status(428)->json([
                    'error' => 'password_change_required',
                    'message' => 'Change your initial password before continuing.',
                ]);
            }
            return $response->redirect('/password/change');
        }

        $request->set('user', $user);

        // Refresh session activity
        Session::set('_last_activity', time());

        return $next($request, $response);
    }

    private function unauthenticated(Request $request, Response $response): Response
    {
        if ($request->expectsJson()) {
            return $response->status(401)->json([
                'error'   => 'unauthenticated',
                'message' => 'Authentication required.',
            ]);
        }
        return $response->redirect('/login?next=' . urlencode($request->path()));
    }
}
