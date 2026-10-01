<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\{Database, Request, Response, Session};
use App\Services\UserService;

/**
 * ReauthController — password re-entry for sensitive actions.
 */
class ReauthController
{
    private UserService $users;

    public function __construct(UserService $users)
    {
        $this->users = $users;
    }

    public function showForm(Request $request, Response $response): Response
    {
        Session::start(config('app.session'));

        if (!Session::isLoggedIn()) {
            return $response->redirect('/login');
        }

        return $response->view('auth/reauth', [
            'locale' => $request->get('locale', 'en'),
            'isRtl'  => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'),
            'title'  => t('auth.reauth.title'),
            'next'   => $request->input('next', '/dashboard'),
        ]);
    }

    public function handle(Request $request, Response $response): Response
    {
        Session::start(config('app.session'));

        $userId   = Session::userId();
        $password = (string) $request->input('password', '');
        $next     = (string) $request->input('next', '/dashboard');

        if (!$userId) {
            return $response->redirect('/login');
        }

        $user = Database::getInstance()->selectOne(
            "SELECT id, password_hash FROM users WHERE id = ? LIMIT 1", [$userId]
        );

        if (!$user || !$this->users->verifyPassword($user, $password)) {
            return $response->view('auth/reauth', [
                'locale' => $request->get('locale', 'en'),
                'isRtl'  => $request->get('is_rtl', false),
                'tenant' => $request->get('tenant'),
                'title'  => t('auth.reauth.title'),
                'next'   => $next,
                'errors' => ['password' => [t('auth.reauth.invalid')]],
            ]);
        }

        Session::markReauthed();

        // Sanitise next — local path only
        if (!str_starts_with($next, '/') || str_starts_with($next, '//')) {
            $next = '/dashboard';
        }

        return $response->redirect($next);
    }
}
