<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};
use App\Helpers\MsisdnHelper;
use App\Services\{UserService, Validator};

/** Tenant staff account administration. */
class StaffController
{
    public function __construct(private UserService $users) {}

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('users.view');
        $rows = Database::getInstance()->select(
            "SELECT u.id, u.name, u.email, u.phone, u.status, u.must_change_password, u.created_at,
                    r.name AS role_name, r.slug AS role_slug
             FROM users u JOIN roles r ON r.id=u.role_id
             WHERE u.tenant_id=? AND r.slug NOT IN ('customer','platform_owner','super_admin')
               AND u.deleted_at IS NULL
             ORDER BY u.name ASC",
            [$request->get('tenant')->id()]
        );

        return $this->view($response, $request, 'admin/staff/index', [
            'title' => 'Staff Accounts', 'staff' => $rows,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('users.manage');
        return $this->view($response, $request, 'admin/staff/create', [
            'title' => 'Create Staff Account', 'roles' => $this->assignableRoles(),
            'errors' => [], 'old' => [],
        ]);
    }

    public function generateVerificationCode(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('users.manage');
        $tenantId = (int)$request->get('tenant')->id();
        $staffId = (int)$request->route('id');
        $db = Database::getInstance();
        $staff = $db->selectOne(
            "SELECT u.id, u.name FROM users u JOIN roles r ON r.id=u.role_id
             WHERE u.id=? AND u.tenant_id=? AND u.status='pending'
               AND u.deleted_at IS NULL
               AND r.slug NOT IN ('customer','platform_owner','super_admin')
             LIMIT 1",
            [$staffId, $tenantId]
        );

        if (!$staff) {
            Session::flash('error', 'A verification code can only be generated for a pending staff account.');
            return $response->redirect('/staff');
        }

        // Cancel older queued codes so a later SMS send cannot deliver a stale code.
        $db->statement(
            "UPDATE notification_queue SET status='cancelled', updated_at=NOW()
             WHERE tenant_id=? AND reference_type='staff_phone_verify' AND reference_id=?
               AND status='pending'",
            [$tenantId, $staffId]
        );
        $otp = $this->users->generateOtp($staffId, 'staff_phone_verify');
        Session::flash('info', 'Verification code for ' . $staff['name'] . ': ' . $otp . '. It expires in 10 minutes; share it directly with the staff member.');
        return $response->redirect('/staff');
    }

    public function resetPassword(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('users.manage');
        $tenantId = (int)$request->get('tenant')->id();
        $staffId = (int)$request->route('id');
        $actorId = (int)($request->get('user')['id'] ?? 0);
        if ($staffId === $actorId) {
            Session::flash('error', 'Use your own profile to change your password.');
            return $response->redirect('/staff');
        }

        $target = Database::getInstance()->selectOne(
            "SELECT u.id, u.name FROM users u JOIN roles r ON r.id=u.role_id
             WHERE u.id=? AND u.tenant_id=? AND u.deleted_at IS NULL
               AND r.slug NOT IN ('customer','platform_owner','super_admin') LIMIT 1",
            [$staffId, $tenantId]
        );
        if (!$target) {
            Session::flash('error', 'Staff account not found.');
            return $response->redirect('/staff');
        }

        $temporaryPassword = bin2hex(random_bytes(6)) . 'aA1!';
        $this->users->resetPassword($staffId, $temporaryPassword);
        Session::flash('warning', 'Temporary password for ' . $target['name'] . ' (shown once): ' . $temporaryPassword . '. Share it directly with the staff member; they must change it at next sign-in. Their active sessions were ended.');
        return $response->redirect('/staff');
    }

    public function updateStatus(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('users.manage');
        $tenantId = (int)$request->get('tenant')->id();
        $staffId = (int)$request->route('id');
        $actorId = (int)($request->get('user')['id'] ?? 0);
        $action = (string)$request->input('action', '');
        $status = match ($action) {
            'enable' => 'active',
            'disable' => 'suspended',
            'block' => 'closed',
            default => null,
        };

        if ($staffId === $actorId || $status === null) {
            Session::flash('error', 'That account action is not allowed.');
            return $response->redirect('/staff');
        }

        $db = Database::getInstance();
        $target = $db->selectOne(
            "SELECT u.id, u.status FROM users u JOIN roles r ON r.id=u.role_id
             WHERE u.id=? AND u.tenant_id=? AND u.deleted_at IS NULL
               AND r.slug NOT IN ('customer','platform_owner','super_admin') LIMIT 1",
            [$staffId, $tenantId]
        );
        if (!$target) {
            Session::flash('error', 'Staff account not found.');
            return $response->redirect('/staff');
        }

        if ($action === 'enable' && $target['status'] === 'pending') {
            Session::flash('error', 'This staff account must complete phone verification before it can be enabled.');
            return $response->redirect('/staff');
        }

        $db->statement('UPDATE users SET status=?, updated_at=NOW() WHERE id=? AND tenant_id=?', [$status, $staffId, $tenantId]);
        Session::flash('success', 'Staff account ' . match ($action) {
            'enable' => 'enabled.', 'disable' => 'disabled.', 'block' => 'blocked.', default => 'updated.',
        });
        return $response->redirect('/staff');
    }

    public function delete(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('users.manage');
        $tenantId = (int)$request->get('tenant')->id();
        $staffId = (int)$request->route('id');
        $actorId = (int)($request->get('user')['id'] ?? 0);
        if ($staffId === $actorId) {
            Session::flash('error', 'You cannot delete your own account.');
            return $response->redirect('/staff');
        }

        $db = Database::getInstance();
        $db->statement(
            "UPDATE users u JOIN roles r ON r.id=u.role_id
             SET u.status='closed', u.deleted_at=NOW(), u.updated_at=NOW()
             WHERE u.id=? AND u.tenant_id=? AND u.deleted_at IS NULL
               AND r.slug NOT IN ('customer','platform_owner','super_admin')",
            [$staffId, $tenantId]
        );
        Session::flash('success', 'Staff account deleted.');
        return $response->redirect('/staff');
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('users.manage');
        $tenant = $request->get('tenant');
        $input = $request->only(['name', 'email', 'phone', 'role_id']);
        $country = $tenant->country();
        $phoneHelper = new MsisdnHelper([
            $country => require base_path("config/countries/{$country}.php"),
        ]);
        $input['phone'] = $phoneHelper->normalize((string)($input['phone'] ?? ''), $country)
            ?? trim((string)($input['phone'] ?? ''));
        $db = Database::getInstance();
        $validator = new Validator($input, $request->get('translator'), $db);
        $validator->required('name')->minLength('name', 2)->maxLength('name', 150)
            ->required('phone')->phone('phone', $tenant->country())
            ->email('email')
            ->required('role_id')->integer('role_id');
        $duplicateErrors = [];

        // The users table has tenant-wide unique indexes that include soft-
        // deleted accounts. Check the same scope here so conflicts return a
        // useful form error instead of a database exception during INSERT.
        $email = trim((string)($input['email'] ?? ''));
        if ($email !== '' && (int)$db->scalar(
            'SELECT COUNT(*) FROM users WHERE tenant_id=? AND email=?',
            [$tenant->id(), $email]
        ) > 0) {
            $duplicateErrors['email'][] = 'This email address is already registered for this tenant.';
        }
        if ($input['phone'] !== '' && (int)$db->scalar(
            'SELECT COUNT(*) FROM users WHERE tenant_id=? AND phone=?',
            [$tenant->id(), $input['phone']]
        ) > 0) {
            $duplicateErrors['phone'][] = 'This phone number is already registered for this tenant.';
        }

        $roleId = (int) ($input['role_id'] ?? 0);
        $roles = $this->assignableRoles();
        $allowedRoleIds = array_map(static fn(array $role): int => (int) $role['id'], $roles);
        if (!in_array($roleId, $allowedRoleIds, true)) {
            $errors = array_merge_recursive($validator->errors(), $duplicateErrors);
            $errors['role_id'][] = 'Choose an available staff role.';
            return $this->createWithErrors($response, $request, $errors, $input, $roles);
        }

        if ($validator->fails() || $duplicateErrors) {
            return $this->createWithErrors($response, $request, array_merge_recursive($validator->errors(), $duplicateErrors), $input, $roles);
        }

        $otp = '';
        $db->transaction(function () use ($tenant, $input, $roleId, $request, $db, &$otp): void {
            $staff = $this->users->create([
                'tenant_id' => $tenant->id(),
                'name' => trim((string) $input['name']),
                'email' => trim((string) ($input['email'] ?? '')) ?: null,
                'phone' => trim((string) $input['phone']),
                'password' => '12345678',
                'role_id' => $roleId,
                'status' => 'pending',
                'must_change_password' => true,
                'preferred_locale' => $request->get('locale', 'en'),
            ]);

            $roleSlug = (string)($db->scalar('SELECT slug FROM roles WHERE id=? LIMIT 1', [$roleId]) ?? '');
            if ($roleSlug === 'driver') {
                $db->statement(
                    "INSERT INTO drivers (tenant_id,user_id,phone,status,created_at,updated_at)
                     VALUES (?,?,?,'active',NOW(),NOW())",
                    [$tenant->id(), $staff['id'], $staff['phone']]
                );
            } elseif ($roleSlug === 'community_collector') {
                $db->statement(
                    "INSERT INTO collectors
                        (tenant_id,user_id,type,phone,status,registered_via,created_at,updated_at)
                     VALUES (?,?,'individual',?,'pending','web',NOW(),NOW())",
                    [$tenant->id(), $staff['id'], $staff['phone']]
                );
            }

            $otp = $this->users->generateOtp((int)$staff['id'], 'staff_phone_verify');
        });

        Session::flash('success', 'Staff account created. Initial password: 12345678. The staff member should sign in with their phone and this password first, then enter the phone OTP and choose a new password.');
        Session::flash('info', 'Verification code for ' . trim((string)$input['name']) . ': ' . $otp . '. It expires in 10 minutes; share it directly with the staff member.');
        return $response->redirect('/staff');
    }

    private function assignableRoles(): array
    {
        return Database::getInstance()->select(
            "SELECT id, name, slug FROM roles
             WHERE tenant_id IS NULL
               AND slug NOT IN ('platform_owner','super_admin','manager','customer')
             ORDER BY name ASC",
            []
        );
    }

    private function createWithErrors(Response $response, Request $request, array $errors, array $old, array $roles): Response
    {
        return $this->view($response, $request, 'admin/staff/create', [
            'title' => 'Create Staff Account', 'roles' => $roles,
            'errors' => $errors, 'old' => $old,
        ]);
    }

    private function view(Response $response, Request $request, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $request->get('locale', 'en'), 'isRtl' => $request->get('is_rtl', false),
            'tenant' => $request->get('tenant'), 'user' => $request->get('user'),
            'gate' => $request->get('gate'),
        ]));
        $file = base_path("app/Views/{$view}.php");
        if (is_file($file)) include $file;
        $content = ob_get_clean();

        return $response->view('layouts/app', array_merge($data, [
            'content' => $content, 'locale' => $request->get('locale', 'en'),
            'isRtl' => $request->get('is_rtl', false), 'tenant' => $request->get('tenant'),
            'user' => $request->get('user'), 'gate' => $request->get('gate'),
        ]));
    }
}
