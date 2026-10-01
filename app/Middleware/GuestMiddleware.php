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
            $user = $this->db->selectOne(
                "SELECT r.slug AS role_slug
                 FROM users u
                 JOIN roles r ON r.id = u.role_id
                 WHERE u.id = ? AND u.deleted_at IS NULL LIMIT 1",
                [$userId]
            );

            $role = $user['role_slug'] ?? '';

            // Customers can still reach staff sign-in to switch accounts.
            if ($role === 'customer' && rtrim($request->path(), '/') === '/login') {
                return $next($request, $response);
            }

            // Send field workers to their workspace instead of the staff dashboard.
            if ($role === 'community_collector') {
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
