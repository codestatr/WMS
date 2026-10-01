<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\{Request, Response, Session};
use App\Services\UserService;

/**
 * VerifyController — handles OTP verification after registration.
 */
class VerifyController
{
    private UserService $users;

    public function __construct(UserService $users)
    {
        $this->users = $users;
    }

    public function showForm(Request $request, Response $response): Response
    {
        Session::start(config('app.session'));
        $userId  = Session::get('verify_user_id');

        if (!$userId) {
            return $response->redirect('/login');
        }

        return $response->view('auth/verify', [
            'locale'   => $request->get('locale', 'en'),
            'isRtl'    => $request->get('is_rtl', false),
            'tenant'   => $request->get('tenant'),
            'title'    => t('auth.verify.title'),
            'channel'  => Session::get('verify_channel', 'email'),
            'destMask' => Session::get('verify_dest_mask', ''),
        ]);
    }

    public function handle(Request $request, Response $response): Response
    {
        Session::start(config('app.session'));

        $userId   = (int) Session::get('verify_user_id');
        $tenantId = (int) Session::get('tenant_id');
        $channel  = Session::get('verify_channel', 'email');
        $otp      = trim((string) $request->input('code', ''));

        if (!$userId) {
            return $response->redirect('/login');
        }

        if (!$this->users->verifyOtp($userId, $otp, 'verify')) {
            Session::flash('error', t('auth.verify.invalid'));
            return $response->redirect('/verify');
        }

        // Activate user
        $this->users->activate($userId);

        if ($channel === 'phone') {
            $this->users->verifyPhone($userId);
        }

        // Clear verification session
        Session::remove('verify_user_id');
        Session::remove('verify_channel');
        Session::remove('verify_dest_mask');

        Session::flash('success', t('auth.register.success'));
        return $response->redirect('/login');
    }
}
