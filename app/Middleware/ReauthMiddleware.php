<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Application, Request, Response, Session};

/**
 * ReauthMiddleware — requires re-authentication for sensitive actions.
 *
 * If the user has not re-authed within the configured window,
 * redirect them to /reauth?next=current_url.
 *
 * Applied to: role changes, refunds, deletions, credential rotation,
 * payout approval, ledger adjustments, permit issuance.
 */
class ReauthMiddleware implements MiddlewareInterface
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $window = (int) config('auth.reauth_window', 300);

        if (!Session::isReauthed($window)) {
            if ($request->expectsJson()) {
                return $response->status(403)->json([
                    'error'   => 'reauth_required',
                    'message' => 'Please re-authenticate to continue.',
                ]);
            }
            return $response->redirect('/reauth?next=' . urlencode($request->fullUrl()));
        }

        return $next($request, $response);
    }
}
