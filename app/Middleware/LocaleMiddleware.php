<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\{Application, Request, Response, Session, Translator};

/**
 * LocaleMiddleware
 *
 * Resolution order:
 *  1. URL prefix  /{locale}/... (for localised public URLs)
 *  2. Explicit user preference (session / DB preference)
 *  3. Tenant default locale
 *  4. Accept-Language header (public pages only)
 *  5. 'en'
 *
 * Sets the active locale on the Translator singleton and on the Request.
 */
class LocaleMiddleware implements MiddlewareInterface
{
    private Application $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function handle(Request $request, Response $response, callable $next): Response
    {
        $supported = $this->app->config('app.supported_locales', ['en']);
        $tenant    = $request->get('tenant');

        $locale = $this->resolveLocale($request, $supported, $tenant);

        // Boot Translator for this request
        $translator = new Translator(
            $this->app->path('lang'),
            $locale,
            $this->app->make(\App\Core\Database::class)
        );

        $request->set('locale', $locale);
        $request->set('translator', $translator);
        $request->set('is_rtl', $translator->isRtl($locale));

        // Expose globally for views
        $GLOBALS['__translator'] = $translator;
        $GLOBALS['__locale']     = $locale;

        return $next($request, $response);
    }

    private function resolveLocale(Request $request, array $supported, ?object $tenant): string
    {
        // 1. URL segment /{locale}/
        $pathParts = array_values(array_filter(explode('/', $request->path())));
        if (!empty($pathParts) && in_array($pathParts[0], $supported, true)) {
            return $pathParts[0];
        }

        // 2. Explicit switch from the language menu
        $requestedLocale = (string) $request->input('locale', '');
        if ($requestedLocale !== '' && in_array($requestedLocale, $supported, true)) {
            Session::set('user_locale', $requestedLocale);
            return $requestedLocale;
        }

        // 3. Session preference
        $sessionLocale = Session::get('user_locale');
        if ($sessionLocale && in_array($sessionLocale, $supported, true)) {
            return $sessionLocale;
        }

        // 4. Tenant default
        if ($tenant) {
            $tenantDefault = $tenant->defaultLocale();
            if (in_array($tenantDefault, $supported, true)) {
                return $tenantDefault;
            }
        }

        // 5. Accept-Language
        $preferred = $request->preferredLocale($supported);
        if (in_array($preferred, $supported, true)) {
            return $preferred;
        }

        return 'en';
    }
}
