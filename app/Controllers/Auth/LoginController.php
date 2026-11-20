<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\{Database, Request, Response, Session};
use App\Helpers\MsisdnHelper;
use App\Models\UserModel;
use App\Services\{UserService, Validator};

/**
 * LoginController
 *
 * Handles email/phone + password login with:
 *  - Login throttling (IP + identifier)
 *  - Optional 2FA redirect
 *  - Session fixation prevention
 *  - Audit log
 */
class LoginController
{
    private UserService $users;

    public function __construct(UserService $users)
    {
        $this->users = $users;
    }

    public function showForm(Request $request, Response $response): Response
    {
        return $response->view('auth/login', [
            'locale'   => $request->get('locale', 'en'),
            'isRtl'    => $request->get('is_rtl', false),
            'tenant'   => $request->get('tenant'),
            'title'    => t('auth.login.title'),
            'next'     => $request->input('next', '/dashboard'),
        ]);
    }

    public function handle(Request $request, Response $response): Response
    {
        $tenant     = $request->get('tenant');
        $tenantId   = $tenant->id();
        $ip         = $request->ip();
        $identifier = trim((string) $request->input('identifier', ''));
        $password   = (string) $request->input('password', '');
        $next       = $request->input('next', '/dashboard');

        $translator = $request->get('translator');

        // ── Throttle ──────────────────────────────────────────────────────────
        $throttle = config('app.throttle.login');
        $failed   = $this->users->recentFailedAttempts($identifier, $throttle['window']);

        if ($failed >= $throttle['max']) {
            $wait = $throttle['window'];
            $this->addFlashOrJson($request, $response, 'error',
                t('auth.login.too_many', [':seconds' => $wait])
            );
            return $response->status(429)->view('auth/login', [
                'locale' => $request->get('locale', 'en'),
                'isRtl'  => $request->get('is_rtl', false),
                'tenant' => $tenant,
                'title'  => t('auth.login.title'),
                'next'   => $next,
                'errors' => ['identifier' => [t('auth.login.too_many', [':seconds' => $wait])]],
            ]);
        }

        // ── Validate input ────────────────────────────────────────────────────
        $v = new Validator(['identifier' => $identifier, 'password' => $password], $translator);
        $v->required('identifier')->required('password');

        if ($v->fails()) {
            return $this->backWithErrors($request, $response, $v->errors(), ['next' => $next]);
        }

        // ── Find user ─────────────────────────────────────────────────────────
        $lookupIdentifier = $identifier;
        if (!filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $country = $tenant->country();
            $countryConfigPath = base_path("config/countries/{$country}.php");
            if (is_file($countryConfigPath)) {
                $phoneHelper = new MsisdnHelper([
                    $country => require $countryConfigPath,
                ]);
                $lookupIdentifier = $phoneHelper->normalize($identifier, $country) ?? $identifier;
            }
        }

        $user = UserModel::findByIdentifier($lookupIdentifier, $tenantId);
        // Preserve compatibility with accounts saved before phone numbers were
        // consistently stored in E.164 format.
        if (!$user && $lookupIdentifier !== $identifier) {
            $user = UserModel::findByIdentifier($identifier, $tenantId);
        }

        if (!$user || !$this->users->verifyPassword($user, $password)) {
            $this->users->recordLoginAttempt($tenantId, $identifier,
                filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone',
                false, $ip);

            return $this->backWithErrors($request, $response,
                ['identifier' => [t('auth.login.invalid')]], ['next' => $next]);
        }

        // ── Account status ────────────────────────────────────────────────────
        if ($user['status'] === 'pending' && !empty($user['must_change_password'])
            && ($user['role_slug'] ?? '') !== 'customer') {
            Session::start(config('app.session'));
            Session::clearAuthenticatedIdentity();
            Session::set('staff_phone_pending_user_id', (int)$user['id']);
            Session::set('staff_phone_pending_tenant_id', $tenantId);
            return $response->redirect('/staff/verify');
        }

        if ($user['status'] !== 'active') {
            return $this->backWithErrors($request, $response,
                ['identifier' => [t('auth.login.account_inactive')]], ['next' => $next]);
        }

        // A successful credential check starts a new account context. Clear a
        // previous admin/customer identity before entering 2FA or login so a
        // pending challenge cannot continue under the old user's session.
        Session::start(config('app.session'));
        Session::clearAuthenticatedIdentity();

        // Field users do not have access to the staff reporting dashboard.
        // Send them to their field workspace when no explicit destination was
        // requested, including after the optional two-factor challenge.
        if ($next === '/dashboard') {
            $hasCollectorProfile = (bool) Database::getInstance()->scalar(
                'SELECT 1 FROM collectors WHERE user_id = ? AND tenant_id = ? AND deleted_at IS NULL LIMIT 1',
                [(int)$user['id'], $tenantId]
            );
            $next = $hasCollectorProfile || ($user['role_slug'] ?? '') === 'community_collector'
                ? '/collector/jobs'
                : (($user['role_slug'] ?? '') === 'driver' ? '/driver/jobs' : $next);
        }

        // ── Record success ────────────────────────────────────────────────────
        $this->users->recordLoginAttempt($tenantId, $identifier,
            filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone',
            true, $ip);

        $this->users->recordLastLogin($user['id'], $ip);

        // ── Rehash if algorithm upgraded ──────────────────────────────────────
        if ($this->users->needsRehash($user)) {
            $this->users->rehash($user['id'], $password);
        }

        // ── 2FA ───────────────────────────────────────────────────────────────
        if ($user['two_factor_method'] !== 'none') {
            // Store pending user ID in session; don't log them in yet
            Session::start(config('app.session'));
            Session::set('2fa_pending_user_id', $user['id']);
            Session::set('2fa_next', $next);
            Session::set('tenant_id', $tenantId);
            return $response->redirect('/two-factor');
        }

        // ── Full login ────────────────────────────────────────────────────────
        Session::start(config('app.session'));
        Session::login($user);

        if (!empty($user['must_change_password'])) {
            return $response->redirect('/password/change');
        }

        // Sanitise redirect target — must be a local path
        $redirectTo = $this->sanitiseNext($next);
        return $response->redirect($redirectTo);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function backWithErrors(Request $req, Response $res, array $errors, array $extra = []): Response
    {
        if ($req->expectsJson()) {
            return $res->status(422)->json(['errors' => $errors]);
        }
        return $res->view('auth/login', array_merge([
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'title'  => t('auth.login.title'),
            'errors' => $errors,
            'old'    => ['identifier' => $req->input('identifier', '')],
        ], $extra));
    }

    private function addFlashOrJson(Request $req, Response $res, string $type, string $msg): void
    {
        if (!$req->expectsJson()) {
            Session::flash($type, $msg);
        }
    }

    private function sanitiseNext(string $next): string
    {
        // Only allow relative paths — never open redirects
        if (!str_starts_with($next, '/') || str_starts_with($next, '//')) {
            return '/dashboard';
        }
        return $next;
    }
}
