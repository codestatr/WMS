<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Application, BaseModel, Request, Response, TenantScope};
use App\Services\TenantResolver;

/**
 * TenantMiddleware
 *
 * Resolves the current tenant from the request and injects it into:
 *  - The Request attributes bag  (request->get('tenant'))
 *  - BaseModel::$tenant          (for automatic query scoping)
 *  - PHP's current timezone
 *
 * Must run before any middleware that reads tenant data.
 */
class TenantMiddleware implements MiddlewareInterface
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $resolver = new TenantResolver(
            $this->app->make(\App\Core\Database::class),
            $this->app->config('app.url', 'http://localhost')
        );

        $host    = $_SERVER['HTTP_HOST']    ?? 'localhost';
        $path    = $_SERVER['REQUEST_URI']  ?? '/';
        $session = $_SESSION ?? [];

        $tenant = $resolver->resolve($host, $path, $session);

        if ($tenant === null) {
            // No tenant found — redirect to install or show a friendly error
            if ($request->expectsJson()) {
                return $response->status(503)->json([
                    'error'   => 'tenant_not_found',
                    'message' => 'No active tenant found for this domain.',
                ]);
            }
            return $response->status(503)->html(
                '<h1>' . e(t('common.auto.service_unavailable')) . '</h1><p>' . e(t('common.auto.tenant_configuration_not_found')) . '</p>'
            );
        }

        // Make tenant available everywhere
        $request->set('tenant', $tenant);
        BaseModel::boot($this->app->make(\App\Core\Database::class), $tenant);

        return $next($request, $response);
    }
}
