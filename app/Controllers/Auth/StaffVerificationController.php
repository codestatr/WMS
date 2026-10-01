<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\{Database, Request, Response, Session};
use App\Helpers\MsisdnHelper;
use App\Services\UserService;

/** Phone OTP activation flow for staff accounts created by tenant managers. */
class StaffVerificationController
{
    public function __construct(private UserService $users) {}

    public function show(Request $request, Response $response): Response
    {
        Session::start(config('app.session'));
        if (!Session::has('staff_phone_pending_user_id')
            || (int)Session::get('staff_phone_pending_tenant_id') !== (int)$request->get('tenant')->id()) {
            Session::flash('info', 'Enter your staff phone number and password first.');
            return $response->redirect('/login');
        }

        return $response->view('auth/staff-verify', [
            'locale' => $request->get('locale', 'en'),
            'isRtl' => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'),
            'title' => 'Verify Staff Phone',
            'errors' => [],
            'old' => [],
        ]);
    }

    public function verify(Request $request, Response $response): Response
    {
        $tenant = $request->get('tenant');
        Session::start(config('app.session'));
        $staffId = (int)Session::get('staff_phone_pending_user_id', 0);
        $code = trim((string)$request->input('code', ''));

        $staff = Database::getInstance()->selectOne(
            "SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id
             WHERE u.tenant_id=? AND u.id=? AND u.status='pending'
               AND u.must_change_password=1 AND r.slug<>'customer'
             LIMIT 1",
            [$tenant->id(), $staffId]
        );

        if (!$staff || !preg_match('/^\d{6}$/', $code)
            || !$this->users->verifyOtp((int)$staff['id'], $code, 'staff_phone_verify')) {
            return $this->formWithError($response, $request, 'The phone number or verification code is invalid or expired.', [
                'phone' => '',
            ]);
        }

        $this->users->activateAfterPhoneVerification((int)$staff['id']);
        Session::remove('staff_phone_pending_user_id');
        Session::remove('staff_phone_pending_tenant_id');
        Session::flash('success', 'Phone verified. Sign in with your password to continue and set a new password.');
        return $response->redirect('/login');
    }

    public function resend(Request $request, Response $response): Response
    {
        $tenant = $request->get('tenant');
        Session::start(config('app.session'));
        $staffId = (int)Session::get('staff_phone_pending_user_id', 0);
        if (!$staffId || (int)Session::get('staff_phone_pending_tenant_id') !== (int)$tenant->id()) {
            Session::flash('info', 'Enter your staff phone number and password first.');
            return $response->redirect('/login');
        }
        $db = Database::getInstance();
        $staff = $db->selectOne(
            "SELECT u.id, u.phone, u.preferred_locale FROM users u JOIN roles r ON r.id=u.role_id
             WHERE u.tenant_id=? AND u.id=? AND u.status='pending'
               AND u.must_change_password=1 AND r.slug<>'customer'
             LIMIT 1",
            [$tenant->id(), $staffId]
        );

        if ($staff) {
            $recentlySent = (int)$db->scalar(
                "SELECT COUNT(*) FROM notification_queue
                 WHERE tenant_id=? AND reference_type='staff_phone_verify' AND reference_id=?
                   AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)",
                [$tenant->id(), $staff['id']]
            );
            if ($recentlySent === 0) {
                $otp = $this->users->generateOtp((int)$staff['id'], 'staff_phone_verify');
                $tenantName = (string)($db->scalar(
                    "SELECT COALESCE(product_name, name) FROM tenants WHERE id=? LIMIT 1",
                    [$tenant->id()]
                ) ?? 'WMS');
                $verifyUrl = request_base_url() . '/staff/verify';
                $body = "Your {$tenantName} staff verification code is {$otp}. It expires in 10 minutes. Verify your account at {$verifyUrl}";
                $db->insert(
                    "INSERT INTO notification_queue
                        (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
                     VALUES (?, 'sms', ?, ?, '', ?, 'pending', 'staff_phone_verify', ?, NOW(), NOW())",
                    [$tenant->id(), $staff['phone'], $staff['preferred_locale'] ?? 'en', $body, $staff['id']]
                );
            }
        }

        Session::flash('info', 'If the number belongs to a pending staff account, a new code has been queued. Please wait one minute before requesting another.');
        return $response->redirect('/staff/verify');
    }

    private function normalizePhone(string $phone, string $country): string
    {
        $helper = new MsisdnHelper([
            $country => require base_path("config/countries/{$country}.php"),
        ]);
        return $helper->normalize($phone, $country) ?? trim($phone);
    }

    private function formWithError(Response $response, Request $request, string $error, array $old): Response
    {
        return $response->view('auth/staff-verify', [
            'locale' => $request->get('locale', 'en'),
            'isRtl' => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'),
            'title' => 'Verify Staff Phone',
            'errors' => ['code' => [$error]],
            'old' => $old,
        ]);
    }
}
