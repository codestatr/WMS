<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\{Request, Response, Session};
use App\Models\UserModel;
use App\Services\{UserService, Validator};

/**
 * PasswordResetController
 *
 * Two steps:
 *  1. Request form → finds user → creates token → queues email
 *  2. Reset form (with token) → validates token → sets new password
 *
 * Timing-safe token comparison; tokens are single-use and expiring.
 * The response to step 1 is always the same string (prevents user enumeration).
 */
class PasswordResetController
{
    private UserService $users;

    public function __construct(UserService $users)
    {
        $this->users = $users;
    }

    // ── Step 1: request ───────────────────────────────────────────────────────

    public function showRequestForm(Request $request, Response $response): Response
    {
        return $response->view('auth/reset-request', [
            'locale' => $request->get('locale', 'en'),
            'isRtl'  => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'),
            'title'  => t('auth.reset.title'),
        ]);
    }

    public function handleRequest(Request $request, Response $response): Response
    {
        $tenant     = $request->get('tenant');
        $tenantId   = $tenant->id();
        $translator = $request->get('translator');
        $email      = strtolower(trim((string) $request->input('email', '')));

        $v = new Validator(['email' => $email], $translator);
        $v->required('email')->email('email');

        // Always show the same message to prevent enumeration
        $genericMessage = t('auth.reset.sent');

        if ($v->fails()) {
            // Still redirect back — don't expose that the email is invalid
            Session::flash('success', $genericMessage);
            return $response->redirect('/forgot-password');
        }

        $user = UserModel::findByEmail($email, $tenantId);

        if ($user && $user['status'] === 'active') {
            $token    = UserModel::createResetToken($tenantId, (int) $user['id']);
            $resetUrl = rtrim(config('app.url'), '/') . '/reset-password?token=' . $token;

            // Dispatch password reset email via notification queue
            $tenantName = \App\Core\Database::getInstance()->scalar(
                "SELECT COALESCE(product_name, name) FROM tenants WHERE id=? LIMIT 1", [$tenantId]
            ) ?? 'WMS';

            \App\Core\Database::getInstance()->insert(
                "INSERT INTO notification_queue
                    (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,'pending','password_reset',?,NOW(),NOW())",
                [
                    $tenantId, 'email', $email,
                    $user['preferred_locale'] ?? 'en',
                    'auth.password_reset',
                    json_encode(['reset_url' => $resetUrl, 'app' => $tenantName, 'name' => $user['name']]),
                    (int)$user['id'],
                ]
            );

            if (config('app.debug')) {
                Session::flash('info', "DEV reset URL: {$resetUrl}");
            }
        }

        Session::flash('success', $genericMessage);
        return $response->redirect('/forgot-password');
    }

    // ── Step 2: reset form ────────────────────────────────────────────────────

    public function showResetForm(Request $request, Response $response): Response
    {
        $token = $request->input('token', '');
        if (!$token) {
            return $response->redirect('/forgot-password');
        }

        return $response->view('auth/reset-password', [
            'locale' => $request->get('locale', 'en'),
            'isRtl'  => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'),
            'title'  => t('auth.reset.title'),
            'token'  => $token,
        ]);
    }

    public function handleReset(Request $request, Response $response): Response
    {
        $tenant     = $request->get('tenant');
        $tenantId   = $tenant->id();
        $translator = $request->get('translator');

        $token    = (string) $request->input('token', '');
        $password = (string) $request->input('password', '');

        $v = new Validator(
            ['token' => $token, 'password' => $password, 'password_confirmation' => $request->input('password_confirmation', '')],
            $translator,
            \App\Core\Database::getInstance(),
            $tenantId
        );
        $v->required('token')->required('password')->password('password')->confirmed('password');

        if ($v->fails()) {
            return $response->view('auth/reset-password', [
                'locale' => $request->get('locale', 'en'),
                'isRtl'  => $request->get('is_rtl', false),
                'tenant' => $tenant,
                'title'  => t('auth.reset.title'),
                'token'  => $token,
                'errors' => $v->errors(),
            ]);
        }

        $resetRow = UserModel::findValidResetToken($token, $tenantId);

        if (!$resetRow) {
            return $response->view('auth/reset-password', [
                'locale' => $request->get('locale', 'en'),
                'isRtl'  => $request->get('is_rtl', false),
                'tenant' => $tenant,
                'title'  => t('auth.reset.title'),
                'token'  => $token,
                'errors' => ['token' => [t('auth.reset.expired')]],
            ]);
        }

        $this->users->changePassword((int) $resetRow['user_id'], $password);
        UserModel::consumeResetToken((int) $resetRow['id']);

        // Revoke all existing sessions for this user (security)
        UserModel::revokeAllSessions((int) $resetRow['user_id']);

        Session::flash('success', t('auth.reset.success'));
        return $response->redirect('/login');
    }
}
