<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\{Request, Response, Session};

class LogoutController
{
    public function handle(Request $request, Response $response): Response
    {
        Session::start(config('app.session'));
        Session::logout();

        if ($request->expectsJson()) {
            return $response->json(['message' => t('auth.logout.success')]);
        }

        return $response->redirect('/login');
    }
}
