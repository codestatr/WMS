<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\{Database, Request, Response, Session};
use App\Models\UserModel;
use App\Services\UserService;

/**
 * TwoFactorController — OTP verification after password login.
 */
class TwoFactorController
{
    private UserService $users;

    public function __construct(UserService $users)
    {
        $this->users = $users;
    }

    public function showForm(Request $request, Response $response): Response
    {
        Session::start(config('app.session'));
        $pendingId = Session::get('2fa_pending_user_id');

        if (!$pendingId) {
            return $response->redirect('/login');
        }

        $user = Database::getInstance()->selectOne("SELECT * FROM users WHERE id = ? LIMIT 1", [(int) $pendingId]);
        $method = $user['two_factor_method'] ?? 'email';

        // Generate and dispatch OTP now (on page load, not on form show — prevents re-dispatch on refresh)
        if (!Session::has('2fa_otp_sent')) {
            $otp = $this->users->generateOtp((int) $pendingId, '2fa');
            Session::set('2fa_otp_sent', true);

            // Dispatch via notification queue
            $tenantId = $request->get('tenant')?->id();
            if ($tenantId) {
                $recipient = $method === 'sms' ? ($user['phone'] ?? '') : ($user['email'] ?? '');
                $channel   = $method === 'sms' ? 'sms' : 'email';
                $tenantName = Database::getInstance()->scalar(
                    "SELECT COALESCE(product_name, name) FROM tenants WHERE id=? LIMIT 1", [$tenantId]
                ) ?? 'WMS';
                if ($recipient) {
                    Database::getInstance()->insert(
                        "INSERT INTO notification_queue
                            (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,'pending','2fa_otp',?,NOW(),NOW())",
                        [
                            $tenantId, $channel, $recipient,
                            $user['preferred_locale'] ?? 'en',
                            'auth.two_factor_otp',
                            json_encode(['code' => $otp, 'app' => $tenantName]),
                            (int)$pendingId,
                        ]
                    );
                }
            }

            if (config('app.debug')) {
                Session::flash('info', "DEV 2FA OTP: {$otp}");
            }
        }

        $dest = $method === 'sms'
            ? substr($user['phone'] ?? '', 0, 4) . '****'
            : preg_replace('/(?<=.{2}).(?=[^@]*@)/', '*', $user['email'] ?? '');

        return $response->view('auth/two-factor', [
            'locale'  => $request->get('locale', 'en'),
            'isRtl'   => $request->get('is_rtl', false),
            'tenant'  => $request->get('tenant'),
            'title'   => t('auth.two_factor.title'),
            'method'  => $method,
            'dest'    => $dest,
        ]);
    }

    public function handle(Request $request, Response $response): Response
    {
        Session::start(config('app.session'));

        $pendingId = (int) Session::get('2fa_pending_user_id');
        $tenantId  = (int) Session::get('tenant_id');
        $next      = Session::get('2fa_next', '/dashboard');
        $otp       = trim((string) $request->input('code', ''));

        if (!$pendingId) {
            return $response->redirect('/login');
        }

        if (!$this->users->verifyOtp($pendingId, $otp, '2fa')) {
            Session::flash('error', t('auth.two_factor.invalid'));
            return $response->redirect('/two-factor');
        }

        $user = Database::getInstance()->selectOne(
            "SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1",
            [$pendingId]
        );

        // Clear pending 2FA state
        Session::remove('2fa_pending_user_id');
        Session::remove('2fa_next');
        Session::remove('2fa_otp_sent');

        Session::login($user);
        $this->users->recordLastLogin($pendingId, $request->ip());

        if (!empty($user['must_change_password'])) {
            return $response->redirect('/password/change');
        }

        return $response->redirect($next);
    }
}
