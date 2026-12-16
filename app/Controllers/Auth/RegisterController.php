<?php

declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\{Request, Response, Session};
use App\Helpers\MsisdnHelper;
use App\Models\UserModel;
use App\Services\{NotificationService, UserService, Validator};

/**
 * RegisterController — handles self-registration for customers.
 *
 * After registration:
 *  - Email → verification email sent
 *  - Phone → SMS OTP sent
 *  - User status remains 'pending' until verified
 */
class RegisterController
{
    private UserService $users;

    public function __construct(UserService $users)
    {
        $this->users = $users;
    }

    public function showForm(Request $request, Response $response): Response
    {
        return $response->view('auth/register', [
            'locale' => $request->get('locale', 'en'),
            'isRtl'  => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'),
            'title'  => t('auth.register.title'),
        ]);
    }

    public function handle(Request $request, Response $response): Response
    {
        $tenant     = $request->get('tenant');
        $tenantId   = $tenant->id();
        $translator = $request->get('translator');

        $input = $request->only(['name', 'email', 'phone', 'password', 'password_confirmation', 'locale']);

        $v = new Validator($input, $translator, \App\Core\Database::getInstance(), $tenantId);

        $v->required('name')->minLength('name', 2)->maxLength('name', 150)
          ->password('password')->confirmed('password');

        // Either email or phone is required (not necessarily both)
        $hasEmail = trim((string) ($input['email'] ?? '')) !== '';
        $hasPhone = trim((string) ($input['phone'] ?? '')) !== '';

        if (!$hasEmail && !$hasPhone) {
            $v->required('email'); // triggers "email required" error
        }

        if ($hasEmail) {
            $v->email('email')
              ->unique('email', 'users', 'email', null, $tenantId);
        }

        if ($hasPhone) {
            $v->phone('phone', $tenant->country());
            // Normalise phone to E.164 before uniqueness check
            $helper       = new MsisdnHelper([
                $tenant->country() => require base_path("config/countries/{$tenant->country()}.php"),
            ]);
            $normalisedPhone = $helper->normalize($input['phone'], $tenant->country()) ?? $input['phone'];
            $v->unique('phone', 'users', 'phone', null, $tenantId);
        }

        if ($v->fails()) {
            return $this->backWithErrors($request, $response, $v->errors(), $input);
        }

        // ── Determine customer role ───────────────────────────────────────────
        $role = \App\Core\Database::getInstance()->selectOne(
            "SELECT id FROM roles WHERE slug = 'customer' AND tenant_id IS NULL LIMIT 1", []
        );

        if (!$role) {
            return $this->backWithErrors($request, $response,
                ['name' => ['System configuration error — please contact support.']], $input);
        }

        // ── Create user ───────────────────────────────────────────────────────
        $user = $this->users->create([
            'tenant_id'        => $tenantId,
            'name'             => trim($input['name']),
            'email'            => $hasEmail ? strtolower(trim($input['email'])) : null,
            'phone'            => $hasPhone ? ($normalisedPhone ?? trim($input['phone'])) : null,
            'password'         => $input['password'],
            'role_id'          => (int) $role['id'],
            'preferred_locale' => $input['locale'] ?? $tenant->defaultLocale(),
            'status'           => 'pending',
        ]);

        // ── Send verification ─────────────────────────────────────────────────
        $otp         = $this->users->generateOtp($user['id'], 'verify');
        $destination = $hasEmail ? $user['email'] : $user['phone'];
        $channel     = $hasEmail ? 'email' : 'sms';

        // Queue verification notification (NotificationService built in Phase 5)
        // For now store in session and redirect to verify page
        Session::start(config('app.session'));
        Session::set('verify_user_id',   $user['id']);
        Session::set('verify_channel',   $channel);
        Session::set('verify_dest_mask', $hasEmail
            ? preg_replace('/(?<=.{2}).(?=[^@]*@)/', '*', $destination)
            : substr($destination, 0, 4) . '****' . substr($destination, -3));
        Session::set('tenant_id', $tenantId);

        // Dispatch verification OTP via notification queue
        if ($destination) {
            $tenantName = \App\Core\Database::getInstance()->scalar(
                "SELECT COALESCE(product_name, name) FROM tenants WHERE id=? LIMIT 1", [$tenantId]
            ) ?? 'WMS';
            \App\Core\Database::getInstance()->insert(
                "INSERT INTO notification_queue
                    (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,'pending','verify_otp',?,NOW(),NOW())",
                [
                    $tenantId, $channel, $destination,
                    $input['locale'] ?? $tenant->defaultLocale(),
                    'auth.verify_email',
                    json_encode(['code' => $otp, 'app' => $tenantName]),
                    $user['id'],
                ]
            );
        }

        if (config('app.debug')) {
            \App\Core\Session::flash('info', "DEV OTP: {$otp}");
        }
        return $response->redirect('/verify');
    }

    private function backWithErrors(Request $req, Response $res, array $errors, array $old = []): Response
    {
        if ($req->expectsJson()) {
            return $res->status(422)->json(['errors' => $errors]);
        }
        return $res->view('auth/register', [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'title'  => t('auth.register.title'),
            'errors' => $errors,
            'old'    => $old,
        ]);
    }
}
