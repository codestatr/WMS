<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Application, Gate, Request, Response};

/**
 * RbacMiddleware
 *
 * Usage in route:  'rbac:customers.create'  or  'rbac:invoices.view,invoices.create'
 *
 * The permission string is passed via request attribute '_rbac_permission',
 * set by the router when parsing the middleware argument.
 */
class RbacMiddleware implements MiddlewareInterface
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $user = $request->get('user');

        if ($user === null) {
            return $this->deny($request, $response, 'Authentication required.');
        }

        $gate = new Gate($this->app->make(\App\Core\Database::class));
        $gate->setUser($user);
        $request->set('gate', $gate);

        $required = $request->get('_rbac_permission');

        if ($required) {
            $permissions = array_map('trim', explode(',', $required));
            foreach ($permissions as $perm) {
                if (!$gate->allows($perm)) {
                    return $this->deny($request, $response, "Permission denied: [{$perm}].");
                }
            }
        }

        return $next($request, $response);
    }

    private function deny(Request $request, Response $response, string $message): Response
    {
        if ($request->expectsJson()) {
            return $response->status(403)->json(['error' => 'forbidden', 'message' => $message]);
        }
        return $response->status(403)->view('errors/403', ['message' => $message]);
    }
}
