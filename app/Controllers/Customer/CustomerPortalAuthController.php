<?php

declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Core\{Database, Request, Response, Session};
use App\Services\UserService;

/**
 * CustomerPortalAuthController — portal-specific authentication.
 *
 * Separate from the staff /login flow.
 * Primary auth method: phone number + OTP (SMS).
 * Secondary: email + password (if the customer has a linked user account).
 *
 * Portal session key: 'portal_customer_id' (distinct from staff session 'user_id').
 *
 * OTP flow:
 *   POST /portal/auth/request-otp  → generate 6-digit OTP, send SMS, store hashed OTP
 *   POST /portal/auth/verify-otp   → verify, create session, redirect to portal
 *
 * Rate limits:
 *   OTP requests: max 3 per phone per 10 min
 *   OTP verify:   max 5 attempts per phone per 10 min (then lock)
 */
class CustomerPortalAuthController
{
    public function __construct(private UserService $users)
    {
    }

    // ── Show login form ───────────────────────────────────────────────────────

    public function showLogin(Request $request, Response $response): Response
    {
        if (Session::get('portal_customer_id')) {
            return $response->redirect('/portal');
        }

        return $this->view($response, $request, 'portal/auth/login', [
            'title'  => 'Customer Portal',
            'errors' => [],
            'old'    => [],
        ]);
    }

    // ── Request OTP ───────────────────────────────────────────────────────────

    public function requestOtp(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $phone    = trim((string)$request->input('phone', ''));

        if (strlen($phone) < 7) {
            return $this->view($response, $request, 'portal/auth/login', [
                'title'  => 'Customer Portal',
                'errors' => ['phone' => ['Please enter a valid phone number.']],
                'old'    => ['phone' => $phone],
            ]);
        }

        // Normalise phone to E.164-ish (strip non-digit except leading +)
        $clean = preg_replace('/[^\d+]/', '', $phone);
        if (!str_starts_with($clean, '+')) $clean = '+' . $clean;

        // Rate limit: 3 OTPs per phone per 10 min
        $recent = (int)$db->scalar(
            "SELECT COUNT(*) FROM portal_otps
             WHERE tenant_id=? AND phone=? AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)",
            [$tenantId, $clean]
        );
        if ($recent >= 3) {
            return $this->view($response, $request, 'portal/auth/login', [
                'title'  => 'Customer Portal',
                'errors' => ['phone' => ['Too many OTP requests. Please wait 10 minutes.']],
                'old'    => ['phone' => $phone],
            ]);
        }

        // Find customer
        $customer = $db->selectOne(
            "SELECT id, name FROM customers
             WHERE tenant_id=? AND phone=? AND deleted_at IS NULL
               AND status NOT IN ('suspended','closed') LIMIT 1",
            [$tenantId, $clean]
        );

        if (!$customer) {
            return $this->view($response, $request, 'portal/auth/login', [
                'title'  => 'Customer Portal',
                'errors' => ['phone' => ['Phone number not found. Please contact support or register below.']],
                'old'    => ['phone' => $phone],
            ]);
        }

        // Generate 6-digit OTP
        $otp     = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash = password_hash($otp, PASSWORD_BCRYPT);

        $db->insert(
            "INSERT INTO portal_otps (tenant_id, customer_id, phone, otp_hash, attempts, expires_at, created_at)
             VALUES (?,?,?,?,0,DATE_ADD(NOW(), INTERVAL 10 MINUTE),NOW())",
            [$tenantId, $customer['id'], $clean, $otpHash]
        );

        // Queue SMS
        $tenantName = $db->scalar("SELECT product_name FROM tenants WHERE id=? LIMIT 1", [$tenantId]) ?? 'WMS';
        $db->insert(
            "INSERT INTO notification_queue
                (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
             VALUES (?,?,?,?,?,?,'pending','portal_otp',?,NOW(),NOW())",
            [$tenantId, 'sms', $clean, 'en', '',
             "Your {$tenantName} portal code: {$otp}. Valid 10 minutes.",
             $customer['id']]
        );

        // Store phone in session for OTP verification step
        Session::set('portal_otp_phone', $clean);
        Session::set('portal_otp_tenant', $tenantId);

        return $this->view($response, $request, 'portal/auth/otp', [
            'title'  => 'Enter Verification Code',
            'phone'  => $clean,
            'errors' => [],
        ]);
    }

    // ── Email/password login ────────────────────────────────────────────────

    public function loginWithPassword(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $email    = strtolower(trim((string)$request->input('email', '')));
        $password = (string)$request->input('password', '');

        $customer = $db->selectOne(
            "SELECT c.id, c.tenant_id, c.name, u.password_hash, u.status AS user_status,
                    r.slug AS role_slug
             FROM customers c
             JOIN users u ON u.id = c.user_id
             JOIN roles r ON r.id = u.role_id
             WHERE c.tenant_id=? AND c.email=? AND c.deleted_at IS NULL
               AND c.status NOT IN ('suspended','closed')
               AND u.tenant_id=? AND u.deleted_at IS NULL AND r.slug='customer'
             LIMIT 1",
            [$tenantId, $email, $tenantId]
        );

        if (!$customer || !in_array($customer['user_status'], ['active', 'pending'], true)
            || !password_verify($password, $customer['password_hash'])) {
            return $this->view($response, $request, 'portal/auth/login', [
                'title'  => 'Customer Portal',
                'errors' => ['email' => ['Email or password is incorrect.']],
                'old'    => ['email' => $email],
            ]);
        }

        Session::set('portal_customer_id', (int)$customer['id']);
        Session::set('portal_tenant_id', $tenantId);
        Session::set('user_locale', $request->get('locale', 'en'));
        session_regenerate_id(true);

        return $response->redirect('/portal');
    }

    // ── Verify OTP ────────────────────────────────────────────────────────────

    public function verifyOtp(Request $request, Response $response): Response
    {
        $tenantId = (int)Session::get('portal_otp_tenant');
        $phone    = (string)Session::get('portal_otp_phone');
        $db       = Database::getInstance();
        $code     = trim((string)$request->input('code', ''));

        if (!$tenantId || $tenantId !== (int)$request->get('tenant')->id() || !$phone || strlen($code) !== 6) {
            Session::remove('portal_otp_phone');
            Session::remove('portal_otp_tenant');
            return $response->redirect('/portal/login');
        }

        // Load most recent valid OTP
        $row = $db->selectOne(
            "SELECT * FROM portal_otps
             WHERE tenant_id=? AND phone=? AND expires_at > NOW() AND used=0
             ORDER BY created_at DESC LIMIT 1",
            [$tenantId, $phone]
        );

        if (!$row || (int)$row['attempts'] >= 5) {
            Session::remove('portal_otp_phone');
            Session::remove('portal_otp_tenant');
            return $this->view($response, $request, 'portal/auth/login', [
                'title'  => 'Customer Portal',
                'errors' => ['_global' => ['Code expired or too many attempts. Please try again.']],
                'old'    => [],
            ]);
        }

        // Increment attempts
        $db->statement("UPDATE portal_otps SET attempts=attempts+1 WHERE id=?", [$row['id']]);

        if (!password_verify($code, $row['otp_hash'])) {
            $remaining = 4 - (int)$row['attempts'];
            return $this->view($response, $request, 'portal/auth/otp', [
                'title'  => 'Enter Verification Code',
                'phone'  => $phone,
                'errors' => ['code' => ["Invalid code. {$remaining} attempt(s) remaining."]],
            ]);
        }

        // Mark OTP used
        $db->statement("UPDATE portal_otps SET used=1 WHERE id=?", [$row['id']]);

        // Establish portal session
        $customer = $db->selectOne(
            "SELECT id FROM customers
             WHERE id=? AND tenant_id=? AND deleted_at IS NULL
               AND status NOT IN ('suspended','closed') LIMIT 1",
            [$row['customer_id'], $tenantId]
        );

        if (!$customer) {
            return $response->redirect('/portal/login');
        }

        Session::set('portal_customer_id', $customer['id']);
        Session::set('portal_tenant_id', $tenantId);
        Session::set('user_locale', $request->get('locale', 'en'));
        Session::remove('portal_otp_phone');
        Session::remove('portal_otp_tenant');
        session_regenerate_id(true);

        // Refresh session ID to prevent fixation
        session_regenerate_id(true);

        return $response->redirect('/portal');
    }

    // ── Register (new customer self-registration) ─────────────────────────────

    public function showRegister(Request $request, Response $response): Response
    {
        if (Session::get('portal_customer_id')) {
            return $response->redirect('/portal');
        }
        return $this->view($response, $request, 'portal/auth/register', [
            'title'  => 'Register',
            'errors' => [],
            'old'    => [],
        ]);
    }

    public function register(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $name   = mb_substr(trim((string)$request->input('name', '')), 0, 200);
        $phone  = preg_replace('/[^\d+]/', '', trim((string)$request->input('phone', '')));
        if (!str_starts_with($phone, '+')) $phone = '+' . $phone;
        $email  = trim((string)$request->input('email', ''));
        $locale = trim((string)$request->input('language', 'en'));
        $password = (string)$request->input('password', '');
        $passwordConfirmation = (string)$request->input('password_confirmation', '');

        $errors = [];
        if (strlen($name) < 2)  $errors['name']  = ['Full name is required.'];
        if (strlen($phone) < 8) $errors['phone'] = ['Valid phone number is required.'];
        if ($email !== '' && strlen($password) < 8) $errors['password'] = ['Password must be at least 8 characters.'];
        if ($email !== '' && $password !== $passwordConfirmation) $errors['password_confirmation'] = ['Passwords do not match.'];

        if (!$errors) {
            $exists = $db->scalar(
                "SELECT id FROM customers WHERE tenant_id=? AND phone=? AND deleted_at IS NULL LIMIT 1",
                [$tenantId, $phone]
            );
            if ($exists) {
                $errors['phone'] = ['This phone number is already registered. Please log in.'];
            }
            if ($email !== '') {
                $emailExists = $db->scalar(
                    "SELECT id FROM customers WHERE tenant_id=? AND email=? AND deleted_at IS NULL LIMIT 1",
                    [$tenantId, $email]
                );
                if ($emailExists) $errors['email'] = ['This email address is already registered. Please log in.'];
            }
        }

        if ($errors) {
            return $this->view($response, $request, 'portal/auth/register', [
                'title'  => 'Register',
                'errors' => $errors,
                'old'    => ['name' => $name, 'phone' => $phone, 'email' => $email, 'language' => $locale],
            ]);
        }

        $userId = null;
        if ($email !== '') {
            $role = $db->selectOne("SELECT id FROM roles WHERE slug='customer' AND tenant_id IS NULL LIMIT 1");
            if (!$role) {
                Session::flash('error', 'Customer account setup is not available yet. Please use phone registration.');
                return $response->redirect('/portal/register');
            }
            $user = $this->users->create([
                'tenant_id' => $tenantId,
                'name' => $name,
                'email' => strtolower($email),
                'phone' => $phone,
                'password' => $password,
                'role_id' => (int)$role['id'],
                'preferred_locale' => $locale,
                'status' => 'active',
            ]);
            $userId = (int)$user['id'];
        }

        $db->insert(
            "INSERT INTO customers
                (tenant_id, uuid, user_id, name, phone, email, language, status,
                 registered_via, source, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,'pending','web','portal',NOW(),NOW())",
            [$tenantId, \App\Core\BaseModel::generateUuid(), $userId, $name, $phone,
             $email ?: null, $locale]
        );

        Session::flash('success', 'Registration submitted. You will receive an SMS with your activation details.');
        return $response->redirect('/portal/login');
    }

    // ── Logout ────────────────────────────────────────────────────────────────

    public function logout(Request $request, Response $response): Response
    {
        Session::remove('portal_customer_id');
        Session::remove('portal_tenant_id');
        return $response->redirect('/portal/login');
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, mixed $requestContext, string $view, array $data): Response
    {
        $httpRequest = $requestContext instanceof Request ? $requestContext : new Request();
        ob_start();
        extract(array_merge($data, [
            'locale' => $httpRequest->get('locale', 'en'),
            'isRtl'  => $httpRequest->get('is_rtl', false),
            'tenant' => $httpRequest->get('tenant'),
        ]));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
        $content = ob_get_clean();

        return $res->view('layouts/portal', array_merge($data, [
            'content' => $content,
            'locale'  => $httpRequest->get('locale', 'en'),
            'isRtl'   => $httpRequest->get('is_rtl', false),
            'tenant'  => $httpRequest->get('tenant'),
            'customer'=> null,
        ]));
    }
}
