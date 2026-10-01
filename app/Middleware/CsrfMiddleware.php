<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Csrf, Request, Response, Session};

/**
 * CSRF middleware — validates tokens on state-changing requests.
 * Exempts: GET, HEAD, OPTIONS, and API routes (those use bearer token auth).
 */
class CsrfMiddleware implements MiddlewareInterface
{
    /** URI prefixes that are exempt from CSRF checks (provider callbacks, API). */
    private const EXEMPT_PREFIXES = [
        '/api/',
        '/iot/',
        '/webhooks/',
        '/ussd/',
        '/sms/callback/',
        '/payment/callback/',
    ];

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $method = strtoupper($request->method());

        // Read-only methods are always safe
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request, $response);
        }

        // Exempt provider callbacks and API routes
        $path = $request->path();
        foreach (self::EXEMPT_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return $next($request, $response);
            }
        }

        if (!Csrf::validate($request)) {
            if ($request->expectsJson()) {
                return $response->status(419)->json([
                    'error'   => 'csrf_token_mismatch',
                    'message' => 'CSRF token mismatch.',
                ]);
            }
            Session::flash('error', 'Your session has expired. Please try again.');
            return $response->redirect($request->header('Referer') ?? '/');
        }

        return $next($request, $response);
    }
}
