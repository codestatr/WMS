<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Database, Request, Response, Session};

/** Redirect logged-in users away from guest-only pages (login, register). */
class GuestMiddleware implements MiddlewareInterface
{
    public function __construct(private Database $db)
    {
    }

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $userId = Session::userId();
        if ($userId !== null) {
            // A signed-in user may intentionally switch to another account.
            // Let the login handler verify the submitted credentials and
            // replace the current identity after successful authentication.
            if (rtrim($request->path(), '/') === '/login') {
                return $next($request, $response);
            }

            $user = $this->db->selectOne(
                "SELECT r.slug AS role_slug,
                        EXISTS(SELECT 1 FROM collectors c WHERE c.user_id=u.id AND c.tenant_id=u.tenant_id AND c.deleted_at IS NULL) AS has_collector_profile
                 FROM users u
                 JOIN roles r ON r.id = u.role_id
                 WHERE u.id = ? AND u.deleted_at IS NULL LIMIT 1",
                [$userId]
            );

            $role = $user['role_slug'] ?? '';

            // Send field workers to their workspace instead of the staff dashboard.
            if ($role === 'community_collector' || !empty($user['has_collector_profile'])) {
                return $response->redirect('/collector/jobs');
            }
            if ($role === 'driver') {
                return $response->redirect('/driver/jobs');
            }

            return $response->redirect('/dashboard');
        }
        return $next($request, $response);
    }
}
