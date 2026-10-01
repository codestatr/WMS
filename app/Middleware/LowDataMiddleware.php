<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Request, Response};

/**
 * LowDataMiddleware — detects and activates low-data mode.
 *
 * Low-data mode strips heavy assets (Tailwind CSS, JS charts, images)
 * and serves a minimal HTML-first layout suited for 2G/EDGE connections.
 *
 * Activation priority (first match wins):
 *   1. Query string:  ?low_data=1  (or =0 to explicitly disable)
 *   2. Cookie:        low_data=1
 *   3. Save-Data header (Chrome on metered connections): Save-Data: on
 *   4. Tenant setting: low_data_default=1
 *
 * The resolved value is stored in the request as 'low_data' (bool)
 * and in a cookie so it persists across pages.
 */
class LowDataMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Response $response, callable $next): Response
    {
        $lowData = $this->resolve($request);

        // Persist choice via cookie (30-day expiry)
        if ($request->input('low_data') !== null) {
            setcookie('low_data', $lowData ? '1' : '0', time() + 86400 * 30, '/', '', false, false);
        }

        $request->set('low_data', $lowData);

        return $next($request, $response);
    }

    private function resolve(Request $request): bool
    {
        // 1. Explicit query string override
        $qs = $request->input('low_data');
        if ($qs !== null) {
            return boolish($qs, false);
        }

        // 2. Cookie
        $cookie = $_COOKIE['low_data'] ?? null;
        if ($cookie !== null) {
            return $cookie === '1';
        }

        // 3. Save-Data header
        $saveData = $request->header('Save-Data');
        if ($saveData && strtolower(trim($saveData)) === 'on') {
            return true;
        }

        // 4. Tenant default
        $tenant = $request->get('tenant');
        if ($tenant) {
            $db = \App\Core\Database::getInstance();
            $setting = $db->scalar(
                "SELECT value FROM tenant_settings WHERE tenant_id=? AND key='low_data_default' LIMIT 1",
                [$tenant->id()]
            );
            if ($setting === '1') return true;
        }

        return false;
    }
}
