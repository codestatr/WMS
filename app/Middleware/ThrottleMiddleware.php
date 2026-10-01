<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Application, Database, Request, Response};

/**
 * ThrottleMiddleware
 *
 * Token-bucket style rate limiter backed by the DB (no Redis needed).
 * Buckets stored in the `settings` table as serialised JSON.
 *
 * Usage in route:  'throttle:login'  or  'throttle:api'  or  'throttle:60,1'
 * Config source: config/app.php → throttle.*
 */
class ThrottleMiddleware implements MiddlewareInterface
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function handle(Request $request, Response $response, callable $next): Response
    {
        // Throttle config passed via route parameter stored in request
        $profile = $request->get('_throttle_profile', 'public');
        $config  = $this->resolveConfig($profile);

        $key  = $this->bucketKey($request, $profile);
        $now  = time();

        $db   = $this->app->make(Database::class);
        $row  = $db->selectOne(
            "SELECT `value` FROM settings WHERE `group` = 'throttle' AND `key` = ? LIMIT 1",
            [$key]
        );

        $bucket = $row ? json_decode($row['value'], true) : null;

        if (!$bucket || ($now - $bucket['window_start']) >= $config['window']) {
            // New window
            $bucket = ['count' => 1, 'window_start' => $now];
        } else {
            $bucket['count']++;
        }

        // Persist bucket
        $db->statement(
            "INSERT INTO settings (`group`, `key`, `value`) VALUES ('throttle', ?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_at` = NOW()",
            [$key, json_encode($bucket)]
        );

        if ($bucket['count'] > $config['max']) {
            $retryAfter = $config['window'] - ($now - $bucket['window_start']);
            $response->header('Retry-After', (string) $retryAfter)
                     ->header('X-RateLimit-Limit', (string) $config['max'])
                     ->header('X-RateLimit-Remaining', '0');

            if ($request->expectsJson()) {
                return $response->status(429)->json([
                    'error'       => 'too_many_requests',
                    'message'     => 'Too many requests. Please wait.',
                    'retry_after' => $retryAfter,
                ]);
            }
            return $response->status(429)->html(
                '<h1>429 Too Many Requests</h1><p>Please wait before trying again.</p>'
            );
        }

        $remaining = max(0, $config['max'] - $bucket['count']);
        $response->header('X-RateLimit-Limit', (string) $config['max'])
                 ->header('X-RateLimit-Remaining', (string) $remaining);

        return $next($request, $response);
    }

    private function resolveConfig(string $profile): array
    {
        // Support 'max,window' inline format
        if (preg_match('/^(\d+),(\d+)$/', $profile, $m)) {
            return ['max' => (int) $m[1], 'window' => (int) $m[2]];
        }

        $config  = $this->app->config('app.throttle', []);
        $profile = strtolower($profile);

        return $config[$profile] ?? ['max' => 60, 'window' => 60];
    }

    private function bucketKey(Request $request, string $profile): string
    {
        $ip     = $request->ip();
        $userId = \App\Core\Session::userId();
        // Scope key to tenant so limits don't bleed across tenants
        $tenantId = $request->get('tenant')?->id() ?? 0;
        $subject  = $userId ? "user:{$userId}" : "ip:{$ip}";
        return "throttle:{$profile}:{$tenantId}:{$subject}";
    }
}
