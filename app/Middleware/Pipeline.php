<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Application;
use App\Core\Request;
use App\Core\Response;

/**
 * Middleware Pipeline
 *
 * Builds an onion of middleware closures and invokes them in order.
 * Each middleware calls $next($request, $response) to continue.
 */
class Pipeline
{
    private Application $app;
    private array       $middleware;
    private Request     $request;
    private Response    $response;

    /**
     * @param string[] $middleware  Class names in App\Middleware\ namespace
     */
    public function __construct(Application $app, array $middleware)
    {
        $this->app        = $app;
        $this->middleware = $middleware;
    }

    public function send(Request $request, Response $response): static
    {
        $this->request  = $request;
        $this->response = $response;
        return $this;
    }

    public function then(callable $destination): Response
    {
        $pipeline = array_reduce(
            array_reverse($this->middleware),
            $this->buildLayer(),
            $destination
        );

        return $pipeline($this->request, $this->response);
    }

    private function buildLayer(): callable
    {
        return function (callable $next, string $middlewareClass) {
            return function (Request $request, Response $response) use ($next, $middlewareClass) {
                $instance = $this->resolveMiddleware($middlewareClass);
                return $instance->handle($request, $response, $next);
            };
        };
    }

    private function resolveMiddleware(string $class): MiddlewareInterface
    {
        // Support short names (e.g. 'auth' → AuthMiddleware) or FQCNs
        if (!str_contains($class, '\\')) {
            $mapped = [
                'auth'     => \App\Middleware\AuthMiddleware::class,
                'guest'    => \App\Middleware\GuestMiddleware::class,
                'csrf'     => \App\Middleware\CsrfMiddleware::class,
                'tenant'   => \App\Middleware\TenantMiddleware::class,
                'throttle' => \App\Middleware\ThrottleMiddleware::class,
                'rbac'     => \App\Middleware\RbacMiddleware::class,
                'locale'   => \App\Middleware\LocaleMiddleware::class,
                'feature'  => \App\Middleware\FeatureFlagMiddleware::class,
                'api_auth' => \App\Middleware\ApiAuthMiddleware::class,
            ];
            $class = $mapped[$class] ?? ('App\\Middleware\\' . ucfirst($class) . 'Middleware');
        }

        return $this->app->make($class);
    }
}
