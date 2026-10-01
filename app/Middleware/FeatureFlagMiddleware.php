<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Application, Request, Response};
use App\Services\FeatureFlags;

/**
 * FeatureFlagMiddleware
 *
 * Blocks routes when a required feature flag is disabled.
 * For IoT routes this returns 404 (not 403) so disabled features
 * are indistinguishable from non-existent routes.
 *
 * Route usage:  'feature:iot_enabled'
 * The flag name is stored in request attribute '_feature_flag'.
 */
class FeatureFlagMiddleware implements MiddlewareInterface
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $flag   = $request->get('_feature_flag');
        $tenant = $request->get('tenant');

        if ($flag) {
            /** @var FeatureFlags $flags */
            $flags = $this->app->make(FeatureFlags::class);

            if (!$flags->enabled($flag, $tenant?->id())) {
                // Return 404 — disabled features look like non-existent routes
                if ($request->expectsJson()) {
                    return $response->status(404)->json([
                        'error'   => 'not_found',
                        'message' => 'The requested resource was not found.',
                    ]);
                }
                return $response->status(404)->view('errors/404');
            }
        }

        return $next($request, $response);
    }
}
