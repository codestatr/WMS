<?php

declare(strict_types=1);

use App\Core\Router;

/**
 * Web routes — Phase 1 + Phase 2
 *
 * Middleware stack reference:
 *   tenant  — resolves & injects current tenant
 *   locale  — resolves & injects locale + Translator
 *   csrf    — validates CSRF token on state-changing requests
 *   auth    — requires authenticated session
 *   guest   — redirects authenticated users away
 *   rbac    — checks a specific permission
 *   reauth  — requires re-authentication within the window
 *
 * @var Router $router
 */

// ── Health ────────────────────────────────────────────────────────────────────
$router->get('/health', fn($req, $res) => $res->json([
    'status'   => 'ok',
    'php'      => PHP_VERSION,
    'intl'     => extension_loaded('intl'),
    'sodium'   => extension_loaded('sodium'),
    'time'     => date('c'),
]));

// ── Root redirect ─────────────────────────────────────────────────────────────
$router->get('/', fn($req, $res) => $res->redirect('/dashboard'));

// ── Plus Code API (used by map picker form.php) ───────────────────────────────
$router->get('/api/v1/plus-code', function ($req, $res) {
    $lat = (float) $req->input('lat', 0);
    $lng = (float) $req->input('lng', 0);
    if ($lat === 0.0 && $lng === 0.0) {
        return $res->status(400)->json(['error' => 'lat and lng required']);
    }
    try {
        $code = \App\Helpers\PlusCode::encode($lat, $lng);
        return $res->json(['code' => $code, 'lat' => $lat, 'lng' => $lng]);
    } catch (\Throwable $e) {
        return $res->status(400)->json(['error' => $e->getMessage()]);
    }
}, ['tenant']);

// ═════════════════════════════════════════════════════════════════════════════
// AUTH (guest-only pages)
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale', 'csrf']], function (Router $r) {

    // Public tenant brand mark. Only serve the current tenant's validated logo.
    $r->get('/tenant-brand-logo', function ($req, $res) {
        $tenant = $req->get('tenant');
        $path = (string) ($tenant?->logoPath() ?? '');
        $tenantId = $tenant?->id() ?? 0;
        if (!preg_match('#^tenants/' . $tenantId . '/logo(?:_[a-f0-9]{12})?\.(png|jpe?g|webp)$#i', $path)) {
            return $res->status(404)->text('Logo not found.');
        }

        $file = storage_path($path);
        if (!is_file($file)) {
            return $res->status(404)->text('Logo not found.');
        }

        $mime = mime_content_type($file) ?: 'application/octet-stream';
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return $res->status(404)->text('Logo not found.');
        }
        return $res->header('Content-Type', $mime)
            ->header('Content-Disposition', 'inline; filename="tenant-logo"')
            ->header('Cache-Control', 'public, max-age=3600')
            ->text((string) file_get_contents($file));
    });

    // Login
    $r->get ('/login',          'Auth\LoginController@showForm',    ['guest']);
    $r->post('/login',          'Auth\LoginController@handle',      ['guest', 'throttle']);

    // Register
    $r->get ('/register',       'Auth\RegisterController@showForm', ['guest']);
    $r->post('/register',       'Auth\RegisterController@handle',   ['guest', 'throttle']);

    // Staff account phone verification
    $r->get ('/staff/verify',        'Auth\StaffVerificationController@show');
    $r->post('/staff/verify',        'Auth\StaffVerificationController@verify');
    $r->post('/staff/verify/resend', 'Auth\StaffVerificationController@resend');

    // Verify OTP (post-registration)
    $r->get ('/verify',         'Auth\VerifyController@showForm');
    $r->post('/verify',         'Auth\VerifyController@handle',     ['csrf']);
    $r->post('/verify/resend',  function ($req, $res) {
        $tenantId = $req->get('tenant')?->id();
        $userId   = \App\Core\Session::userId();

        if ($tenantId && $userId) {
            $db   = \App\Core\Database::getInstance();
            $user = $db->selectOne("SELECT phone, preferred_locale FROM users WHERE id=? AND tenant_id=? LIMIT 1", [$userId, $tenantId]);

            if ($user && $user['phone']) {
                // Generate new OTP and queue SMS
                $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $db->statement(
                    "UPDATE users SET two_factor_secret=?, updated_at=NOW() WHERE id=?",
                    [password_hash($otp, PASSWORD_BCRYPT), $userId]
                );
                $tenantName = $db->scalar("SELECT COALESCE(product_name, name) FROM tenants WHERE id=? LIMIT 1", [$tenantId]) ?? 'WMS';
                $db->insert(
                    "INSERT INTO notification_queue
                        (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
                     VALUES (?,?,?,?,?,?,'pending','otp_resend',?,NOW(),NOW())",
                    [
                        $tenantId, 'sms', $user['phone'],
                        $user['preferred_locale'] ?? 'en',
                        'auth.verify_otp',
                        json_encode(['code' => $otp, 'app' => $tenantName]),
                        $userId,
                    ]
                );
                \App\Core\Session::flash('info', 'Verification code resent.');
            } else {
                \App\Core\Session::flash('warning', 'No phone number on file. Contact support.');
            }
        } else {
            \App\Core\Session::flash('info', 'Verification code resent.');
        }
        return $res->redirect('/verify');
    });

    // Two-factor
    $r->get ('/two-factor',     'Auth\TwoFactorController@showForm');
    $r->post('/two-factor',     'Auth\TwoFactorController@handle');

    // Password reset
    $r->get ('/forgot-password','Auth\PasswordResetController@showRequestForm', ['guest']);
    $r->post('/forgot-password','Auth\PasswordResetController@handleRequest',   ['guest', 'throttle']);
    $r->get ('/reset-password', 'Auth\PasswordResetController@showResetForm');
    $r->post('/reset-password', 'Auth\PasswordResetController@handleReset');

    // Re-auth (requires session, not guest)
    $r->get ('/reauth',         'Auth\ReauthController@showForm',   ['auth']);
    $r->post('/reauth',         'Auth\ReauthController@handle',     ['auth']);

    // Logout
    $r->post('/logout',         'Auth\LogoutController@handle',     ['auth']);
    $r->get ('/logout',         'Auth\LogoutController@handle');  // GET logout for convenience
});

// ═════════════════════════════════════════════════════════════════════════════
// AUTHENTICATED ADMIN / STAFF ROUTES
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

  // ── Staff profile ────────────────────────────────────────────────────────
  $r->get ('/profile', 'Admin\ProfileController@show');
  $r->post('/profile', 'Admin\ProfileController@update');
  $r->post('/profile/password', 'Admin\ProfileController@updatePassword');
  $r->get ('/password/change', 'Auth\RequiredPasswordChangeController@show');
  $r->post('/password/change', 'Auth\RequiredPasswordChangeController@update');

  // Tenant staff access
  $r->get ('/staff',        'Admin\StaffController@index');
  $r->get ('/staff/create', 'Admin\StaffController@create');
  $r->post('/staff',        'Admin\StaffController@store');
  $r->post('/staff/{id}/verification-code', 'Admin\StaffController@generateVerificationCode');
  $r->get ('/staff/{id}/password-reset', function ($request, $response) {
      \App\Core\Session::flash('info', 'Use the Reset Password action on the staff list to generate a temporary password.');
      return $response->redirect('/staff');
  });
  $r->post('/staff/{id}/password-reset', 'Admin\StaffController@resetPassword');
  $r->post('/staff/{id}/status', 'Admin\StaffController@updateStatus');
  $r->post('/staff/{id}/delete', 'Admin\StaffController@delete');

  // HR, attendance, leave, payroll and employee self-service
  $r->get ('/hr', 'Admin\HrController@index');
  $r->get ('/hr/employees/pdf', 'Admin\HrController@employeeRecordsPdf');
  $r->get ('/hr/employees/import-template', 'Admin\HrController@employeeImportTemplate');
  $r->post('/hr/employees/import', 'Admin\HrController@startEmployeeImport');
  $r->post('/hr/employees/import/{id}/process', 'Admin\HrController@processEmployeeImport');
  $r->post('/hr/employees/{id}', 'Admin\HrController@saveEmployee');
  $r->get ('/hr/attendance', 'Admin\HrController@attendance');
  $r->post('/hr/attendance', 'Admin\HrController@recordAttendance');
  $r->get ('/hr/leave', 'Admin\HrController@leave');
  $r->post('/hr/leave/{id}/review', 'Admin\HrController@reviewLeave');
  $r->get ('/hr/payroll', 'Admin\HrController@payroll');
  $r->post('/hr/payroll', 'Admin\HrController@generatePayroll');
  $r->post('/hr/payroll/{id}/submit', 'Admin\HrController@submitPayroll');
  $r->post('/hr/payroll/{id}/approve', 'Admin\HrController@approvePayroll');
  $r->post('/hr/payroll/{id}/paid', 'Admin\HrController@markPayrollPaid');
  $r->get ('/hr/payroll/{id}/pdf', 'Admin\HrController@payrollPdf');
  $r->get ('/hr/payroll/{id}', 'Admin\HrController@payrollDetail');
  $r->get ('/my/payroll', 'Admin\HrController@myPayroll');
  $r->get ('/my/payroll/{id}/pdf', 'Admin\HrController@myPayrollPdf');
  $r->get ('/my/leave', 'Admin\HrController@myLeave');
  $r->post('/my/leave', 'Admin\HrController@requestLeave');

    // ── Dashboard — wired to DashboardController in Phase 10 section below ────
    // (stub removed — real route registered in Phase 10 group)

    // ── Customers ─────────────────────────────────────────────────────────────
    $r->get ('/customers',                'Admin\CustomerController@index');
    $r->get ('/customers/create',         'Admin\CustomerController@create');
    $r->post('/customers',                'Admin\CustomerController@store');
    $r->get ('/customers/export',         'Admin\CustomerController@export');
    $r->get ('/customers/import',         'Admin\CustomerController@importForm');
    $r->post('/customers/import',         'Admin\CustomerController@import');
    $r->get ('/customers/{id}',           'Admin\CustomerController@show');
    $r->post('/customers/{id}/portal-account', 'Admin\CustomerController@savePortalAccount');
    $r->get ('/customers/{id}/invoices',  'Admin\CustomerController@invoicesShortcut');
    $r->get ('/customers/{id}/tickets',   'Admin\CustomerController@ticketsShortcut');
    $r->get ('/customers/{id}/edit',      'Admin\CustomerController@edit');
    $r->put ('/customers/{id}',           'Admin\CustomerController@update');
    $r->post('/customers/{id}',           'Admin\CustomerController@update');   // _method=PUT from forms
    $r->delete('/customers/{id}',         'Admin\CustomerController@destroy');
    $r->post('/customers/{id}/delete',    'Admin\CustomerController@destroy');  // _method=DELETE from forms

    // ── Properties ────────────────────────────────────────────────────────────
    $r->get ('/properties',                        'Admin\PropertyController@index');
    $r->get ('/properties/create',                 'Admin\PropertyController@create');
    $r->post('/properties',                        'Admin\PropertyController@store');
    $r->get ('/properties/{id}',                   'Admin\PropertyController@show');
    $r->get ('/properties/{id}/edit',              'Admin\PropertyController@edit');
    $r->put ('/properties/{id}',                   'Admin\PropertyController@update');
    $r->post('/properties/{id}',                   'Admin\PropertyController@update');
    $r->delete('/properties/{id}',                 'Admin\PropertyController@destroy');
    $r->post('/properties/{id}/delete',            'Admin\PropertyController@destroy');
    $r->post('/properties/{id}/units',             'Admin\PropertyController@storeUnit');
    $r->post('/properties/{id}/assign',            'Admin\PropertyController@assignOccupant');
    $r->post('/properties/{id}/vacate',            'Admin\PropertyController@vacateOccupant');

    // ── Plans ─────────────────────────────────────────────────────────────────
    $r->get ('/plans',                'Admin\PlanController@index');
    $r->get ('/plans/create',         'Admin\PlanController@create');
    $r->post('/plans',                'Admin\PlanController@store');
    $r->get ('/plans/{id}/edit',      'Admin\PlanController@edit');
    $r->put ('/plans/{id}',           'Admin\PlanController@update');
    $r->post('/plans/{id}',           'Admin\PlanController@update');
    $r->delete('/plans/{id}',         'Admin\PlanController@destroy');
    $r->post('/plans/{id}/delete',    'Admin\PlanController@destroy');

    // ── Subscriptions ─────────────────────────────────────────────────────────
    $r->get ('/subscriptions',                             'Admin\SubscriptionController@all');
    $r->get ('/customers/{customer_id}/subscriptions',     'Admin\SubscriptionController@index');
    $r->post('/customers/{customer_id}/subscriptions',     'Admin\SubscriptionController@store');
    $r->post('/subscriptions/{id}/cancel',                 'Admin\SubscriptionController@cancel');
    $r->post('/subscriptions/{id}/pause',                  'Admin\SubscriptionController@pause');
    $r->post('/subscriptions/{id}/resume',                 'Admin\SubscriptionController@resume');
    $r->post('/subscriptions/{id}/change-plan',            'Admin\SubscriptionController@changePlan');

    // ── Contracts ─────────────────────────────────────────────────────────────
    $r->get ('/customers/{customer_id}/contracts',                         'Admin\ContractController@index');
    $r->post('/customers/{customer_id}/contracts',                         'Admin\ContractController@store');
    $r->post('/customers/{customer_id}/contracts/{id}/renew',              'Admin\ContractController@renew');

    // ── Service locations (mini API used by JS picker) ────────────────────────
    $r->get('/customers/{customer_id}/locations', function ($req, $res) {
        $tenantId   = $req->get('tenant')->id();
        $customerId = (int) $req->route('customer_id');
        $locations  = \App\Models\ServiceLocationModel::forCustomer($customerId, $tenantId);
        return $res->json($locations);
    });

    $r->post('/customers/{customer_id}/locations', function ($req, $res) {
        $req->get('gate')?->authorize('customers.edit');
        $tenantId   = $req->get('tenant')->id();
        $customerId = (int) $req->route('customer_id');
        $input      = $req->only(['label','lat','lng','plus_code','notes']);

        $customer = \App\Models\CustomerModel::findBy([
            'id' => $customerId,
            'tenant_id' => $tenantId,
        ]);
        if (!$customer) throw new \App\Core\Exceptions\NotFoundException('Customer not found.');

        $label = trim((string) ($input['label'] ?? ''));
        if ($label === '') {
            if ($req->expectsJson()) return $res->status(422)->json(['error' => 'Location name is required.']);
            \App\Core\Session::flash('error', 'Location name is required.');
            return $res->redirect("/customers/{$customerId}");
        }

        $id = \App\Models\ServiceLocationModel::createForCustomer(array_merge($input, [
            'tenant_id'   => $tenantId,
            'customer_id' => $customerId,
            'label'       => mb_substr($label, 0, 150),
            'is_primary'  => 0,
        ]));

        if (!$req->expectsJson()) {
            \App\Core\Session::flash('success', 'Service location saved.');
            return $res->redirect("/customers/{$customerId}");
        }
        return $res->json(['id' => $id]);
    });

    // ── Plus Code decode (admin) ──────────────────────────────────────────────
    $r->get('/plus-code/decode', function ($req, $res) {
        $code   = (string) $req->input('code', '');
        $result = \App\Models\ServiceLocationModel::decodePlusCode($code);
        return $result
            ? $res->json($result)
            : $res->status(400)->json(['error' => 'Invalid Plus Code']);
    });

});

// ═════════════════════════════════════════════════════════════════════════════
// PUBLIC PAGES (no auth, but tenant + locale resolved)
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale']], function (Router $r) {

    // Public pages — implemented in Phase 8 (PublicController)
    // These routes were originally stubs; the real implementations are
    // appended at the bottom of this file in the Phase 8 section.
    // Keeping this group empty so the router doesn't shadow the later routes.
});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 3: ZONES, ROUTES, SCHEDULES, VEHICLES, DRIVERS, BINS, COMPLIANCE
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // ── Zones ─────────────────────────────────────────────────────────────────
    $r->get ('/zones',                 'Admin\ZoneController@index');
    $r->get ('/zones/create',          'Admin\ZoneController@create');
    $r->post('/zones',                 'Admin\ZoneController@store');
    $r->get ('/zones/{id}',            'Admin\ZoneController@show');
    $r->get ('/zones/{id}/edit',       'Admin\ZoneController@edit');
    $r->put ('/zones/{id}',            'Admin\ZoneController@update');
    $r->post('/zones/{id}',            'Admin\ZoneController@update');   // _method=PUT
    $r->delete('/zones/{id}',          'Admin\ZoneController@destroy');
    $r->post('/zones/{id}/delete',     'Admin\ZoneController@destroy');

    // ── Routes ────────────────────────────────────────────────────────────────
    $r->get ('/routes',                         'Admin\RouteController@index');
    $r->get ('/routes/create',                  'Admin\RouteController@create');
    $r->post('/routes',                         'Admin\RouteController@store');
    $r->get ('/routes/{id}',                    'Admin\RouteController@show');
    $r->get ('/routes/{id}/edit',               'Admin\RouteController@edit');
    $r->put ('/routes/{id}',                    'Admin\RouteController@update');
    $r->post('/routes/{id}',                    'Admin\RouteController@update');
    $r->delete('/routes/{id}',                  'Admin\RouteController@destroy');
    $r->post('/routes/{id}/delete',             'Admin\RouteController@destroy');

    // Route stops sub-resource
    $r->get ('/routes/{id}/stops',              'Admin\RouteController@show');
    $r->post('/routes/{id}/stops',              'Admin\RouteController@addStop');
    $r->post('/routes/{id}/stops/{stop_id}/remove', 'Admin\RouteController@removeStop');

    // Drag-drop reorder — JSON endpoint, no CSRF needed (bearer-equivalent: auth session)
    $r->post('/routes/{id}/reorder',            'Admin\RouteController@reorderStops');

    // Route optimisation
    $r->post('/routes/{id}/optimize',           'Admin\RouteController@optimize');

    // Printable route sheet (PDF or HTML)
    $r->get('/routes/{id}/sheet',               'Admin\RouteSheetController@show');

    // ── Schedules ─────────────────────────────────────────────────────────────
    $r->get ('/schedules',                      'Admin\ScheduleController@index');
    $r->post('/schedules/generate',             'Admin\ScheduleController@generate');
    $r->post('/schedules/{id}/cancel',          'Admin\ScheduleController@cancel');

    // ── Vehicles ──────────────────────────────────────────────────────────────
    $r->get ('/vehicles',                       'Admin\VehicleController@index');
    $r->get ('/vehicles/create',                'Admin\VehicleController@create');
    $r->post('/vehicles',                       'Admin\VehicleController@store');
    $r->get ('/vehicles/{id}',                  'Admin\VehicleController@show');
    $r->get ('/vehicles/{id}/edit',             'Admin\VehicleController@edit');
    $r->put ('/vehicles/{id}',                  'Admin\VehicleController@update');
    $r->post('/vehicles/{id}',                  'Admin\VehicleController@update');
    $r->delete('/vehicles/{id}',                'Admin\VehicleController@destroy');
    $r->post('/vehicles/{id}/delete',           'Admin\VehicleController@destroy');
    $r->post('/vehicles/{id}/maintenance',      'Admin\VehicleController@storeMaintenance');
    $r->post('/vehicles/{id}/fuel',             'Admin\VehicleController@storeFuel');

    // ── Drivers ───────────────────────────────────────────────────────────────
    $r->get ('/drivers',                        'Admin\DriverController@index');
    $r->get ('/drivers/create',                 'Admin\DriverController@create');
    $r->post('/drivers',                        'Admin\DriverController@store');
    $r->get ('/drivers/{id}',                   'Admin\DriverController@show');
    $r->get ('/drivers/{id}/edit',              'Admin\DriverController@edit');
    $r->put ('/drivers/{id}',                   'Admin\DriverController@update');
    $r->post('/drivers/{id}',                   'Admin\DriverController@update');
    $r->post('/drivers/{id}/safety',            'Admin\DriverController@storeSafetyRecord');

    // ── Bins ──────────────────────────────────────────────────────────────────
    $r->get ('/bins',                           'Admin\BinController@index');
    $r->get ('/bins/create',                    'Admin\BinController@create');
    $r->post('/bins',                           'Admin\BinController@store');
    $r->get ('/bins/{id}',                      'Admin\BinController@show');
    $r->get ('/bins/{id}/edit',                 'Admin\BinController@edit');
    $r->put ('/bins/{id}',                      'Admin\BinController@update');
    $r->post('/bins/{id}',                      'Admin\BinController@update');
    $r->delete('/bins/{id}',                    'Admin\BinController@destroy');
    $r->post('/bins/{id}/delete',               'Admin\BinController@destroy');
    $r->post('/bins/{id}/fill',                 'Admin\BinController@updateFill');
    $r->get ('/bins/{id}/label',                'Admin\BinController@printLabel');

    // ── Equipment inventory ───────────────────────────────────────────────────
    $r->get ('/inventory', 'Admin\\InventoryController@index');
    $r->post('/inventory', 'Admin\\InventoryController@store');
    $r->post('/inventory/{id}/movement', 'Admin\\InventoryController@movement');

    // Bin lookup by QR code value (used by driver PWA scanner)
    $r->get('/bins/lookup', function ($req, $res) {
        $code     = strtoupper(trim((string) $req->input('code', '')));
        $tenantId = $req->get('tenant')->id();
        if (!$code) return $res->status(400)->json(['error' => 'code required']);
        $bin = \App\Models\BinModel::findByCode($code, $tenantId);
        return $bin
            ? $res->json($bin)
            : $res->status(404)->json(['error' => 'Bin not found']);
    });

    // ── Compliance ────────────────────────────────────────────────────────────
    $r->get ('/compliance',                         'Admin\ComplianceController@index');
    $r->get ('/compliance/create',                  'Admin\ComplianceController@create');
    $r->post('/compliance',                         'Admin\ComplianceController@store');
    $r->get ('/compliance/{id}',                    'Admin\ComplianceController@show');
    $r->put ('/compliance/{id}',                    'Admin\ComplianceController@update');
    $r->post('/compliance/{id}',                    'Admin\ComplianceController@update');
    $r->post('/compliance/{id}/documents',          'Admin\ComplianceController@uploadDocument');

    // ── Storage file serving (private files via authenticated download) ────────
    $r->get('/storage/{path...}', function ($req, $res) {
        $path = rawurldecode((string) ($req->route('path') ?? ''));
        $path = str_replace('\\', '/', $path);
        $segments = explode('/', $path);
        if ($path === '' || str_contains($path, "\0") || in_array('.', $segments, true) || in_array('..', $segments, true)) {
            return $res->status(404)->text('File not found.');
        }

        $tenantId = (int)$req->get('tenant')->id();
        $tenantPrefixes = [
            "uploads/attachments/{$tenantId}/",
            "uploads/photos/{$tenantId}/",
            "attachments/{$tenantId}/",
            "photos/{$tenantId}/",
        ];
        $tenantFile = false;
        foreach ($tenantPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $tenantFile = true;
                break;
            }
        }
        if (!$tenantFile) {
            return $res->status(404)->text('File not found.');
        }

        $storageRoot = realpath(storage_path());
        if ($storageRoot === false) {
            return $res->status(404)->text('File not found.');
        }
        $candidates = [storage_path($path)];
        // Older uploads stored paths without the physical "uploads/" prefix.
        if (!str_starts_with($path, 'uploads/')) {
            $candidates[] = storage_path('uploads/' . $path);
        }
        $full = false;
        foreach ($candidates as $candidate) {
            $resolved = realpath($candidate);
            if ($resolved === false || !is_file($resolved)) {
                continue;
            }
            $rootPrefix = rtrim($storageRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            $withinRoot = DIRECTORY_SEPARATOR === '\\'
                ? str_starts_with(strtolower($resolved), strtolower($rootPrefix))
                : str_starts_with($resolved, $rootPrefix);
            if ($withinRoot) {
                $full = $resolved;
                break;
            }
        }
        if ($full === false) {
            return $res->status(404)->text('File not found.');
        }

        $ext  = strtolower(pathinfo($full, PATHINFO_EXTENSION));

        // Only serve safe attachment types
        $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'csv'];
        if (!in_array($ext, $allowed)) {
            return $res->status(403)->text('File type not allowed.');
        }

        return $res->inlineFile($full, basename($full));
    });

});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 4: PICKUP REQUESTS, COLLECTION TASKS, WASTE RECORDS, DRIVER/COLLECTOR PWA
// ═════════════════════════════════════════════════════════════════════════════

// ── Admin: Pickup Requests ────────────────────────────────────────────────────
$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    $r->get ('/pickup-requests',                          'Admin\PickupRequestController@index');
    $r->get ('/pickup-requests/{id}',                     'Admin\PickupRequestController@show');
    $r->post('/pickup-requests/{id}/quote',               'Admin\PickupRequestController@quote');
    $r->post('/pickup-requests/{id}/approve',             'Admin\PickupRequestController@approve');
    $r->post('/pickup-requests/{id}/schedule',            'Admin\PickupRequestController@schedule');
    $r->post('/pickup-requests/{id}/cancel',              'Admin\PickupRequestController@cancel');

    // ── Admin: Collection Tasks ───────────────────────────────────────────────
    $r->get ('/tasks',                    'Admin\TaskController@index');
    $r->get ('/tasks/{id}/proof',          'Admin\TaskController@proofPhoto');
    $r->post('/tasks/{id}/assign',        'Admin\TaskController@assign');
    $r->post('/tasks/process-missed',     'Admin\TaskController@processMissed');

    // ── Admin: Waste Records ──────────────────────────────────────────────────
    $r->get ('/waste',                        'Admin\WasteRecordController@index');
    $r->get ('/waste/create',                 'Admin\WasteRecordController@create');
    $r->post('/waste',                        'Admin\WasteRecordController@store');
    $r->get ('/waste/manifests',              'Admin\WasteRecordController@manifests');
    $r->get ('/waste/manifests/create',       'Admin\WasteRecordController@createManifest');
    $r->post('/waste/manifests',              'Admin\WasteRecordController@storeManifest');
    $r->get ('/waste/manifests/{id}/pdf',     'Admin\WasteRecordController@manifestPdf');

});

// ── Driver PWA (auth required, uses driver layout) ────────────────────────────
$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf']], function (Router $r) {

    // Job list and detail
    $r->get('/driver/jobs',              'Driver\PwaController@jobs');
    $r->get('/driver/map',               'Driver\PwaController@map');
    $r->get('/driver/tasks/{id}',        'Driver\PwaController@jobDetail');
    $r->get('/driver/summary',           'Driver\PwaController@summary');
    $r->get('/driver/profile',           'Driver\PwaController@profile');
    $r->post('/driver/profile',          'Driver\PwaController@updateProfile');

    // Task actions — also consumed by offline sync replay
    $r->post('/driver/tasks/{id}/complete', 'Driver\PwaController@complete');
    $r->post('/driver/tasks/{id}/start',    'Driver\PwaController@start');
    $r->post('/driver/tasks/{id}/skip',     'Driver\PwaController@skip');
    $r->post('/driver/tasks/{id}/problem',  'Driver\PwaController@problem');

    // End-of-day report (stub — stores mileage/cash hand-over; full in Phase 7)
    $r->post('/driver/end-of-day', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $userId   = \App\Core\Session::userId();
        $db       = \App\Core\Database::getInstance();
        $driver   = $db->selectOne(
            "SELECT id FROM drivers WHERE user_id = ? AND tenant_id = ? AND status = 'active' LIMIT 1",
            [$userId, $tenantId]
        );
        $date = (string) $req->input('date', date('Y-m-d'));
        $cash = $req->input('cash_collected', '0');
        $odometer = $req->input('odometer_end');
        if (!$driver || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !is_numeric($cash) || (float)$cash < 0 || ($odometer !== null && $odometer !== '' && (!is_numeric($odometer) || (float)$odometer < 0))) {
            \App\Core\Session::flash('error', 'Unable to submit the report. Check the date, odometer and cash values.');
            return $res->redirect('/driver/end-of-day');
        }
        $db->statement(
            "INSERT INTO driver_end_of_day_reports (tenant_id,driver_id,report_date,odometer_end,cash_collected_minor,notes,submitted_by)
             VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE odometer_end=VALUES(odometer_end), cash_collected_minor=VALUES(cash_collected_minor), notes=VALUES(notes), submitted_by=VALUES(submitted_by), updated_at=NOW()",
            [$tenantId, $driver['id'], $date, ($odometer === '' ? null : $odometer), (int) round((float)$cash), mb_substr((string)$req->input('notes',''), 0, 4000), $userId]
        );
        \App\Core\Session::flash('success', 'End-of-day report saved.');
        return $res->redirect('/driver/summary?date=' . urlencode($date));
    });

    // Offline sync endpoint — receives batched actions from IndexedDB queue
    $r->post('/driver/sync', 'Driver\PwaController@sync');

    // Collector jobs (uses same auth group, different layout section)
    $r->get('/collector/jobs',           'Driver\PwaController@collectorJobs');
    $r->get('/collector/map',            'Driver\PwaController@map');
    $r->get('/collector/profile',         'Driver\PwaController@collectorProfile');
    $r->get('/collector/earnings',       function ($req, $res) {
        $tenantId  = $req->get('tenant')->id();
        $userId    = \App\Core\Session::userId();
        $collector = \App\Core\Database::getInstance()->selectOne(
            "SELECT id FROM collectors WHERE user_id = ? AND tenant_id = ? LIMIT 1",
            [$userId, $tenantId]
        );
        if (!$collector) return $res->redirect('/collector/jobs');
        $earnings = \App\Core\Database::getInstance()->select(
            "SELECT * FROM collector_earnings WHERE tenant_id = ? AND collector_id = ?
             ORDER BY created_at DESC LIMIT 50",
            [$tenantId, $collector['id']]
        );
        // Render inline (full earnings view built in Phase 7)
        ob_start();
        $currency = $req->get('tenant')->currencyCode();
        ?>
<div class="space-y-4">
  <h2 class="font-bold text-lg">My Earnings</h2>
  <?php if (empty($earnings)): ?>
    <div class="card text-center py-8 text-muted"><p>No earnings yet.</p></div>
  <?php else: ?>
    <?php foreach ($earnings as $e): ?>
      <div class="card flex items-center justify-between">
        <div>
          <p class="text-sm font-medium"><?= htmlspecialchars(ucwords(str_replace('_',' ',$e['type'])),ENT_QUOTES,'UTF-8') ?></p>
          <p class="text-xs text-muted"><?= htmlspecialchars(substr($e['created_at'],0,10),ENT_QUOTES,'UTF-8') ?></p>
        </div>
        <div class="text-end">
          <p class="font-bold text-brand-800"><?= format_money((int)$e['amount_minor'], $currency) ?></p>
          <span class="badge badge-<?= $e['status']==='paid'?'success':($e['status']==='pending'?'warning':'neutral') ?> text-xs">
            <?= htmlspecialchars(ucfirst($e['status']),ENT_QUOTES,'UTF-8') ?>
          </span>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
  <a href="/collector/jobs" class="btn-secondary w-full justify-center">← Back to Jobs</a>
</div>
        <?php
        $content = ob_get_clean();
        return $res->view('layouts/driver', [
            'title'   => 'My Earnings',
            'content' => $content,
            'locale'  => $req->get('locale','en'),
            'isRtl'   => $req->get('is_rtl',false),
            'tenant'  => $req->get('tenant'),
            'user'    => $req->get('user'),
        ]);
    });
});

// ── Customer portal: pickup request ───────────────────────────────────────────
$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf']], function (Router $r) {

    $r->get ('/portal/pickup-request',       'Admin\PickupRequestController@createPortal');
    $r->post('/portal/pickup-request',       'Admin\PickupRequestController@storePortal');
    $r->get ('/portal/pickup-request/{id}',  function ($req, $res) {
        // Status tracker for a specific request
        $id       = (int) $req->route('id');
        $tenantId = $req->get('tenant')->id();
        $pr       = \App\Models\PickupRequestModel::findBy(['id' => $id, 'tenant_id' => $tenantId]);

        if (!$pr) return $res->status(404)->view('errors/404');

        // Show the portal form view with this request highlighted
        return $res->view('portal/pickup_request', [
            'title'  => 'Request Status',
            'locale' => $req->get('locale','en'),
            'isRtl'  => $req->get('is_rtl',false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'errors' => [],
            'old'    => [],
        ]);
    });
});

// ── Service worker (must be served from root scope) ───────────────────────────
// Served statically from public/sw.js — no PHP controller needed.
// The public/.htaccess serves it directly with correct headers.
// Ensure: Content-Type: application/javascript; Service-Worker-Allowed: /

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 5: BILLING, PAYMENTS, NOTIFICATIONS, TICKETS
// ═════════════════════════════════════════════════════════════════════════════

// ── Payment callbacks — NO auth, NO CSRF (provider HTTP posts) ────────────────
// Unguessable per-tenant secret embedded in URL path.
$router->group(['middleware' => ['tenant']], function (Router $r) {
    $r->post('/payment/callback/{provider}/{secret}/{type}', 'PaymentCallbackController@handle');
    $r->post('/payment/callback/{provider}/{secret}',        'PaymentCallbackController@handle');
});

// ── Authenticated billing & ticket routes ─────────────────────────────────────
$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // ── Invoices ──────────────────────────────────────────────────────────────
    $r->get ('/invoices',                          'Admin\InvoiceController@index');
    $r->get ('/invoices/create',                   'Admin\InvoiceController@create');
    $r->post('/invoices',                          'Admin\InvoiceController@store');
    $r->get ('/quotations',                        'Admin\QuotationController@index');
    $r->get ('/quotations/create',                 'Admin\QuotationController@create');
    $r->post('/quotations',                        'Admin\QuotationController@store');
    $r->get ('/quotations/{id}',                   'Admin\QuotationController@show');
    $r->post('/quotations/{id}/send',              'Admin\QuotationController@send');
    $r->get ('/invoices/unallocated',              'Admin\InvoiceController@unallocated');
    $r->get ('/invoices/{id}/pdf',                 'Admin\InvoiceController@pdf');
    $r->get ('/invoices/{id}',                     'Admin\InvoiceController@show');
    $r->post('/invoices/{id}/send',                'Admin\InvoiceController@send');
    $r->post('/invoices/{id}/void',                'Admin\InvoiceController@void');
    $r->post('/invoices/{id}/pay',                 'Admin\InvoiceController@recordPayment');
    $r->post('/invoices/{id}/credit-note',         'Admin\InvoiceController@creditNote');
    $r->post('/invoices/unallocated/{id}/allocate','Admin\InvoiceController@allocate');

    // ── Receipt PDF (payment-scoped) ──────────────────────────────────────────
    $r->get('/invoices/receipts/{payment_id}',     'Admin\InvoiceController@receipt');

    // ── Payment ledger ───────────────────────────────────────────────────────
    $r->get('/payments',                          'Admin\PaymentController@index');

    // ── STK Push prompt (admin-initiated) ─────────────────────────────────────
    $r->post('/payments/push-prompt', function ($req, $res) {
        $req->get('gate')?->authorize('payments.record');
        $tenant    = $req->get('tenant');
        $tenantId  = $tenant->id();
        $msisdn    = (string) $req->input('msisdn', '');
        $amount    = (int)    $req->input('amount_minor', 0);
        $accountRef= (string) $req->input('account_ref', '');

        if (!$msisdn || $amount <= 0) {
            return $res->status(422)->json(['error' => 'msisdn and amount_minor required']);
        }

        $db       = \App\Core\Database::getInstance();
        $secrets  = new \App\Services\SecretsService($db, env('SECRETS_KEY', str_repeat('0', 64)));
        $registry = new \App\Adapters\Payment\AdapterRegistry($db, $secrets);
        $adapter  = $registry->momoForTenant($tenantId);

        $result = $adapter->pushPrompt($msisdn, $amount, $accountRef, 'WMS Payment');

        // Log momo_request
        $db->insert(
            "INSERT INTO momo_requests
                (tenant_id, provider, type, msisdn, amount_minor, currency_code,
                 account_ref, provider_request_id, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,'pending',NOW(),NOW())",
            [$tenantId, $adapter->providerSlug(), 'stk_push', $msisdn, $amount,
             $adapter->currencyCode(), $accountRef, $result['request_id'] ?? '']
        );

        return $res->json($result);
    });

    // ── Tickets ───────────────────────────────────────────────────────────────
    $r->get ('/tickets',                    'Admin\TicketController@index');
    $r->get ('/tickets/create',             'Admin\TicketController@create');
    $r->post('/tickets',                    'Admin\TicketController@store');
    $r->get ('/tickets/{id}',               'Admin\TicketController@show');
    $r->post('/tickets/{id}/reply',         'Admin\TicketController@reply');
    $r->post('/tickets/{id}/assign',        'Admin\TicketController@assign');
    $r->post('/tickets/{id}/resolve',       'Admin\TicketController@resolve');
    $r->post('/tickets/{id}/close',         'Admin\TicketController@close');

    // ── Notification templates ────────────────────────────────────────────────
    $r->get ('/notifications/templates',                   'Admin\NotificationTemplateController@index');
    $r->get ('/notifications/templates/{id}/edit',         'Admin\NotificationTemplateController@edit');
    $r->put ('/notifications/templates/{id}',              'Admin\NotificationTemplateController@update');
    $r->post('/notifications/templates/{id}',              'Admin\NotificationTemplateController@update');

    // ── In-app notifications (JSON — for notification bell) ───────────────────
    $r->get('/notifications/unread', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $userId   = \App\Core\Session::userId();
        $rows     = \App\Core\Database::getInstance()->select(
            "SELECT id, subject, body, created_at FROM notifications
             WHERE tenant_id = ? AND user_id = ? AND is_read = 0
             ORDER BY created_at DESC LIMIT 20",
            [$tenantId, $userId]
        );
        return $res->json(['count' => count($rows), 'items' => $rows]);
    });

    $r->post('/notifications/{id}/read', function ($req, $res) {
        $id     = (int) $req->route('id');
        $userId = \App\Core\Session::userId();
        \App\Core\Database::getInstance()->statement(
            "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?",
            [$id, $userId]
        );
        return $res->json(['success' => true]);
    });

    $r->post('/notifications/read-all', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $userId   = \App\Core\Session::userId();
        \App\Core\Database::getInstance()->statement(
            "UPDATE notifications SET is_read = 1, read_at = NOW()
             WHERE tenant_id = ? AND user_id = ? AND is_read = 0",
            [$tenantId, $userId]
        );
        return $res->json(['success' => true]);
    });

    // ── Portal: open a support ticket ─────────────────────────────────────────
    $r->get ('/portal/support',       'Admin\TicketController@create');
    $r->post('/portal/support',       'Admin\TicketController@store');
    $r->get ('/portal/support/{id}',  'Admin\TicketController@show');

});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 6: USSD, SMS ADAPTERS, SIMULATORS
// ═════════════════════════════════════════════════════════════════════════════

// ── USSD endpoints — NO auth, NO CSRF (provider HTTP POSTs) ─────────────────
// Tenant resolved from service_code or embedded secret.
$router->group(['middleware' => []], function (Router $r) {

    // Africa's Talking and generic providers
    $r->post('/ussd/{provider}',          'UssdController@handle');
    $r->post('/ussd/{provider}/{secret}', 'UssdController@handle');

    // SMS inbound MO callback
    $r->post('/sms/inbound/{provider}/{secret}',  'SmsController@inbound');
    $r->post('/sms/inbound/{provider}',           'SmsController@inbound');

    // SMS delivery report callback
    $r->post('/sms/delivery/{provider}/{secret}', 'SmsController@delivery');
    $r->post('/sms/delivery/{provider}',          'SmsController@delivery');
});

// ── Authenticated admin SMS & USSD management ────────────────────────────────
$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // SMS outbox, inbox, opt-outs
    $r->get('/sms',                                    'Admin\SmsAdminController@index');
    $r->get('/sms/inbox',                              'Admin\SmsAdminController@inbox');
    $r->get('/sms/opt-outs',                           'Admin\SmsAdminController@optOuts');
    $r->get('/sms/{outbox_id}/delivery-reports',       'Admin\SmsAdminController@deliveryReports');
    // USSD simulator (staff only)
    $r->get('/ussd/simulator',                         'Admin\UssdSimulatorController@show');

    // SMS encoding info API (for template editor character counter enhancement)
    $r->post('/api/v1/sms/encode-info', function ($req, $res) {
        $text = (string) $req->input('text', '');
        if (strlen($text) > 5000) {
            return $res->status(422)->json(['error' => 'Text too long for analysis']);
        }
        $info = \App\Services\SmsEncodingService::info($text);
        return $res->json($info);
    });

    // Send a manual SMS (admin tool)
    $r->post('/sms/send', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $msisdn   = (string) $req->input('msisdn', '');
        $body     = (string) $req->input('body', '');

        if (!$msisdn || !$body) {
            return $res->status(422)->json(['error' => 'msisdn and body required']);
        }

        // Check opt-out
        $db       = \App\Core\Database::getInstance();
        $optedOut = $db->scalar(
            "SELECT COUNT(*) FROM sms_outbox WHERE tenant_id = ? AND msisdn = ? AND status = 'opted_out' LIMIT 1",
            [$tenantId, $msisdn]
        );

        if ((int) $optedOut > 0) {
            return $res->status(422)->json(['error' => 'This number has opted out of SMS.']);
        }

        // Queue via notification_queue
        $db->insert(
            "INSERT INTO notification_queue
                (tenant_id, channel, recipient, locale, subject, body, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,'pending',NOW(),NOW())",
            [$tenantId, 'sms', $msisdn, 'en', '', $body]
        );

        return $res->json(['queued' => true]);
    });

    // Keyword aliases management
    $r->get('/sms/keywords', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $aliases  = $db->select(
            "SELECT * FROM keyword_aliases WHERE (tenant_id = ? OR tenant_id IS NULL) ORDER BY locale_code, action, keyword",
            [$tenantId]
        );
        ob_start();
        $gate   = $req->get('gate');
        $locale = $req->get('locale', 'en');
        $isRtl  = $req->get('is_rtl', false);
        $tenant = $req->get('tenant');
        $user   = $req->get('user');
        ?>
        <div class="space-y-4">
          <div class="flex items-center justify-between flex-wrap gap-4">
            <h2 class="text-xl font-bold text-brand-800">SMS / USSD Keyword Aliases</h2>
            <button type="button" class="btn-secondary text-sm" onclick="document.getElementById('add-keyword').classList.toggle('hidden')">+ Add Alias</button>
          </div>
          <p class="text-sm text-muted">Define local-language keywords that map to system actions. Used by both USSD and inbound SMS routing.</p>

          <form id="add-keyword" method="POST" action="/sms/keywords" class="card space-y-3 hidden">
            <?= csrf_field() ?>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
              <div>
                <label class="form-label text-xs">Locale</label>
                <select name="locale_code" class="form-input">
                  <?php foreach (config('app.supported_locales', ['en','sw']) as $l): ?>
                    <option value="<?= e($l) ?>"><?= e(strtoupper($l)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <label class="form-label text-xs">Keyword *</label>
                <input type="text" name="keyword" class="form-input" required>
              </div>
              <div>
                <label class="form-label text-xs">Action *</label>
                <select name="action" class="form-input" required>
                  <?php foreach (['pay','balance','missed','stop','help','register','report','jobs','confirm','earnings'] as $a): ?>
                    <option value="<?= e($a) ?>"><?= e(ucfirst($a)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="flex items-end">
                <button type="submit" class="btn-primary w-full"><?= te('action.save') ?></button>
              </div>
            </div>
          </form>

          <div class="card p-0 overflow-x-auto">
            <?php if (empty($aliases)): ?>
              <div class="p-8 text-center text-muted"><p><?= te('general.no_results') ?></p></div>
            <?php else: ?>
              <table class="table-brand">
                <thead><tr><th>Locale</th><th>Keyword</th><th>Action</th><th>Scope</th><th><span class="sr-only">Delete</span></th></tr></thead>
                <tbody>
                  <?php foreach ($aliases as $a): ?>
                    <tr>
                      <td class="text-sm"><?= e(strtoupper($a['locale_code'])) ?></td>
                      <td class="font-mono"><?= e($a['keyword']) ?></td>
                      <td><span class="badge badge-info text-xs"><?= e(ucfirst($a['action'])) ?></span></td>
                      <td class="text-xs text-muted"><?= $a['tenant_id'] ? 'Tenant' : 'Global' ?></td>
                      <td class="text-end">
                        <?php if ($a['tenant_id'] && $gate?->allows('settings.manage')): ?>
                          <form method="POST" action="/sms/keywords/<?= (int)$a['id'] ?>" class="inline">
                            <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
                            <button type="submit" class="text-sm text-red-600 hover:underline"
                                    data-confirm="<?= te('general.confirm_delete') ?>"><?= te('action.delete') ?></button>
                          </form>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>
        </div>
        <?php
        $content = ob_get_clean();
        return $res->view('layouts/app', [
            'content' => $content, 'title' => 'Keyword Aliases',
            'locale' => $locale, 'isRtl' => $isRtl,
            'tenant' => $tenant, 'user' => $user, 'gate' => $gate,
        ]);
    });

    $r->post('/sms/keywords', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $db->insert(
            "INSERT INTO keyword_aliases (tenant_id, locale_code, action, keyword, created_at) VALUES (?,?,?,?,NOW())",
            [$tenantId, $req->input('locale_code','en'), $req->input('action','help'), strtolower(trim($req->input('keyword',''))) ]
        );
        \App\Core\Session::flash('success', t('general.saved'));
        return $res->redirect('/sms/keywords');
    });

    $r->delete('/sms/keywords/{id}', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        \App\Core\Database::getInstance()->statement(
            "DELETE FROM keyword_aliases WHERE id = ? AND tenant_id = ?",
            [(int)$req->route('id'), $req->get('tenant')->id()]
        );
        \App\Core\Session::flash('success', t('general.deleted'));
        return $res->redirect('/sms/keywords');
    });
    $r->post('/sms/keywords/{id}/delete', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        \App\Core\Database::getInstance()->statement(
            "DELETE FROM keyword_aliases WHERE id = ? AND tenant_id = ?",
            [(int)$req->route('id'), $req->get('tenant')->id()]
        );
        return $res->redirect('/sms/keywords');
    });

});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 7: COLLECTOR MANAGEMENT, PAYOUTS, CASH HANDOVERS
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // ── Collectors ────────────────────────────────────────────────────────────
    $r->get ('/collectors',                         'Admin\CollectorController@index');
    $r->get ('/collectors/create',                  'Admin\CollectorController@create');
    $r->post('/collectors',                         'Admin\CollectorController@store');
    $r->get ('/collectors/{id}',                    'Admin\CollectorController@show');
    $r->get ('/collectors/{id}/edit',               'Admin\CollectorController@edit');
    $r->put ('/collectors/{id}',                    'Admin\CollectorController@update');
    $r->post('/collectors/{id}',                    'Admin\CollectorController@update');    // _method=PUT
    $r->delete('/collectors/{id}',                  'Admin\CollectorController@destroy');
    $r->post('/collectors/{id}/delete',             'Admin\CollectorController@destroy');   // _method=DELETE

    // Status transitions
    $r->post('/collectors/{id}/approve',            'Admin\CollectorController@approve');
    $r->post('/collectors/{id}/suspend',            'Admin\CollectorController@suspend');
    $r->post('/collectors/{id}/reactivate',         'Admin\CollectorController@reactivate');
    $r->post('/collectors/{id}/earnings/manual',    'Admin\CollectorController@recordEarning');

    // Manual task assignment
    $r->post('/collectors/{id}/assign',             'Admin\CollectorController@assign');

    // Recompute performance score
    $r->post('/collectors/{id}/score',              'Admin\CollectorController@recomputeScore');

    // ── Payout batches ────────────────────────────────────────────────────────
    $r->get ('/payouts',                            'Admin\PayoutController@index');
    $r->get ('/payouts/create',                     'Admin\PayoutController@create');
    $r->post('/payouts',                            'Admin\PayoutController@store');
    $r->get ('/payouts/{id}',                       'Admin\PayoutController@show');
    $r->get ('/payouts/{id}/export',                'Admin\PayoutController@export');

    // Workflow
    $r->post('/payouts/{id}/submit',                'Admin\PayoutController@submit');
    $r->post('/payouts/{id}/approve',               'Admin\PayoutController@approve');
    $r->post('/payouts/{id}/reject',                'Admin\PayoutController@reject');
    $r->post('/payouts/{id}/disburse',              'Admin\PayoutController@disburse');
    $r->post('/payouts/{id}/retry',                 'Admin\PayoutController@retryFailed');
    $r->post('/payouts/{id}/items/{item_id}/paid',  'Admin\PayoutController@markItemPaid');

    // ── Cash handovers ────────────────────────────────────────────────────────
    $r->get ('/cash-handovers',                     'Admin\CashHandoverController@index');
    $r->get ('/cash-handovers/reconciliation',      'Admin\CashHandoverController@reconciliation');
    $r->get ('/cash-handovers/{id}',                'Admin\CashHandoverController@show');
    $r->post('/cash-handovers/{id}/confirm',        'Admin\CashHandoverController@confirm');
    $r->post('/cash-handovers/{id}/reject',         'Admin\CashHandoverController@reject');

    // ── Collector earnings credit (JSON — called by TaskController on complete) ──
    $r->post('/collectors/{id}/earnings', function ($req, $res) {
        $req->get('gate')?->authorize('collectors.manage');
        $tenantId    = $req->get('tenant')->id();
        $collectorId = (int) $req->route('id');
        $taskId      = (int) $req->input('task_id', 0);
        $amount      = (int) $req->input('amount_minor', 0);
        $type        = (string) $req->input('type', 'collection');

        if (!$taskId || $amount <= 0) {
            return $res->status(422)->json(['error' => 'task_id and amount_minor required']);
        }

        \App\Models\CollectorModel::creditEarning($collectorId, $tenantId, $taskId, $amount, $type);
        return $res->json(['ok' => true]);
    });

    // ── Collector score batch recompute (admin cron-equivalent UI action) ────
    $r->post('/collectors/recompute-scores', function ($req, $res) {
        $req->get('gate')?->authorize('collectors.manage');
        $tenantId = $req->get('tenant')->id();
        $from     = $req->input('period_start');
        $to       = $req->input('period_end');
        $db       = \App\Core\Database::getInstance();
        $scoring  = new \App\Services\CollectorScoringService($db);
        $scoring->computeForTenant($tenantId, $from ?: null, $to ?: null);
        \App\Core\Session::flash('success', 'Scores recomputed for all active collectors.');
        return $res->redirect('/collectors');
    });
});

// ── Driver: end-of-day full form (replaces Phase 4 audit-log stub) ────────────
$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf']], function (Router $r) {

    $r->get('/driver/end-of-day', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $date     = $req->input('date', date('Y-m-d'));
        $currency = $req->get('tenant')->currencyCode();
        ob_start();
        ?>
        <div class="max-w-md space-y-4">
          <h2 class="text-lg font-bold text-brand-800">End of Day Report</h2>
          <form method="POST" action="/cash-handovers" class="card space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="handover_date" value="<?= htmlspecialchars($date,ENT_QUOTES,'UTF-8') ?>">
            <div>
              <label class="form-label">Cash Collected (<?= htmlspecialchars($currency,ENT_QUOTES,'UTF-8') ?>)</label>
              <input type="number" name="amount_submitted" step="0.01" min="0" value="0.00" class="form-input" required>
            </div>
            <div>
              <label class="form-label">Odometer End (km)</label>
              <input type="number" name="odometer_end" min="0" class="form-input" placeholder="Optional">
            </div>
            <div>
              <label class="form-label">Notes</label>
              <textarea name="notes" rows="2" class="form-input" placeholder="Any incidents or notes…"></textarea>
            </div>
            <button type="submit" class="btn-primary w-full">Submit Handover</button>
          </form>
        </div>
        <?php
        $content = ob_get_clean();
        return $res->view('layouts/driver', [
            'title'   => 'End of Day',
            'content' => $content,
            'locale'  => $req->get('locale','en'),
            'isRtl'   => $req->get('is_rtl',false),
            'tenant'  => $req->get('tenant'),
            'user'    => $req->get('user'),
        ]);
    });

    // Cash handover submit is handled by CashHandoverController@store
    $r->post('/cash-handovers', 'Admin\CashHandoverController@store');
});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 8: PUBLIC PAGES, ANNOUNCEMENTS, REWARDS
// ═════════════════════════════════════════════════════════════════════════════

// ── Public pages (no auth, tenant + locale resolved) ─────────────────────────
$router->group(['middleware' => ['tenant', 'locale']], function (Router $r) {

    $r->get('/calendar',          'Public\PublicController@calendar');
    $r->get('/sorting-guide',     'Public\PublicController@sortingGuide');
    $r->get('/faq',               'Public\PublicController@faq');
    $r->get('/privacy',           'Public\PublicController@privacy');
    $r->get('/terms',             'Public\PublicController@terms');
    $r->get('/announcements',     'Public\PublicController@announcements');

    // Dumping report — GET form + POST submit (CSRF enforced on POST inside handler)
    $r->get ('/report-dumping',   'Public\PublicController@dumpingReport');
    $r->post('/report-dumping',   'Public\PublicController@submitDumpingReport');
});

// ── Admin: Announcements ──────────────────────────────────────────────────────
$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    $r->get ('/announcements/create',           'Admin\AnnouncementController@create');
    $r->get ('/announcements/manage',           'Admin\AnnouncementController@index');
    $r->post('/announcements',                  'Admin\AnnouncementController@store');
    $r->get ('/announcements',                  'Admin\AnnouncementController@index');
    $r->get ('/announcements/{id}/edit',        'Admin\AnnouncementController@edit');
    $r->put ('/announcements/{id}',             'Admin\AnnouncementController@update');
    $r->post('/announcements/{id}',             'Admin\AnnouncementController@update');   // _method=PUT
    $r->post('/announcements/{id}/publish',     'Admin\AnnouncementController@publish');
    $r->post('/announcements/{id}/unpublish',   'Admin\AnnouncementController@unpublish');
    $r->post('/announcements/{id}/pin',         'Admin\AnnouncementController@togglePin');
    $r->delete('/announcements/{id}',           'Admin\AnnouncementController@destroy');
    $r->post('/announcements/{id}/delete',      'Admin\AnnouncementController@destroy');  // _method=DELETE

    // ── Rewards ───────────────────────────────────────────────────────────────

    // Rules
    $r->get ('/rewards/rules',                         'Admin\RewardsController@rules');
    $r->post('/rewards/rules',                         'Admin\RewardsController@storeRule');
    $r->put ('/rewards/rules/{id}',                    'Admin\RewardsController@updateRule');
    $r->post('/rewards/rules/{id}',                    'Admin\RewardsController@updateRule');   // _method=PUT
    $r->delete('/rewards/rules/{id}',                  'Admin\RewardsController@deleteRule');
    $r->post('/rewards/rules/{id}/delete',             'Admin\RewardsController@deleteRule');

    // Catalogue
    $r->get ('/rewards/catalogue',                     'Admin\RewardsController@catalogue');
    $r->post('/rewards/catalogue',                     'Admin\RewardsController@storeCatalogueItem');
    $r->put ('/rewards/catalogue/{id}',                'Admin\RewardsController@updateCatalogueItem');
    $r->post('/rewards/catalogue/{id}',                'Admin\RewardsController@updateCatalogueItem'); // _method=PUT
    $r->delete('/rewards/catalogue/{id}',              'Admin\RewardsController@deleteCatalogueItem');
    $r->post('/rewards/catalogue/{id}/delete',         'Admin\RewardsController@deleteCatalogueItem');

    // Ledger + manual adjustment
    $r->get ('/rewards/ledger',                        'Admin\RewardsController@ledger');
    $r->post('/rewards/adjust',                        'Admin\RewardsController@adjust');

    // Redemptions
    $r->get ('/rewards/redemptions',                   'Admin\RewardsController@redemptions');
    $r->post('/rewards/redemptions/{id}/fulfil',       'Admin\RewardsController@fulfil');
    $r->post('/rewards/redemptions/{id}/cancel',       'Admin\RewardsController@cancelRedemption');

    // Convenience redirect /rewards → /rewards/rules
    $r->get('/rewards', fn($req, $res) => $res->redirect('/rewards/rules'));

    // ── Admin sorting guide / FAQ management ──────────────────────────────────

    // Sorting guide items (inline management)
    $r->get('/sorting-guide/manage', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $items    = $db->select(
            "SELECT sg.*, sg.item_name AS name, sg.how_to_dispose AS description, wc.name AS category_name
             FROM sorting_guide_items sg
             LEFT JOIN waste_categories wc ON wc.id = sg.waste_category_id
             WHERE sg.tenant_id = ? ORDER BY sg.sort_order ASC",
            [$tenantId]
        );
        $categories = $db->select(
            "SELECT * FROM waste_categories WHERE (tenant_id=? OR tenant_id IS NULL) AND is_active=1 ORDER BY name",
            [$tenantId]
        );
        ob_start();
        $gate = $req->get('gate'); $locale = $req->get('locale','en'); $isRtl = $req->get('is_rtl',false);
        $tenant = $req->get('tenant'); $user = $req->get('user');
        ?>
        <div class="space-y-4">
          <div class="flex items-center justify-between flex-wrap gap-4">
            <h2 class="text-xl font-bold text-brand-800">Sorting Guide Items</h2>
            <a href="/sorting-guide" target="_blank" class="btn-secondary text-sm">Preview Public Page ↗</a>
          </div>
          <form method="POST" action="/sorting-guide/manage" class="card space-y-3">
            <?= csrf_field() ?>
            <h3 class="font-semibold text-sm">Add Item</h3>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
              <div class="col-span-2"><label class="form-label text-xs">Name (EN)</label><input type="text" name="name" class="form-input" required maxlength="150"></div>
              <div><label class="form-label text-xs">Category</label>
                <select name="waste_category_id" class="form-input">
                  <option value="">— None —</option>
                  <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
                </select>
              </div>
              <div><label class="form-label text-xs">Sort Order</label><input type="number" name="sort_order" class="form-input" value="0"></div>
              <div class="col-span-2"><label class="form-label text-xs">Description</label><input type="text" name="description" class="form-input" maxlength="300"></div>
              <div class="col-span-2"><label class="form-label text-xs">Tips</label><input type="text" name="tips" class="form-input" maxlength="300"></div>
              <div><label class="form-label text-xs">Examples</label><input type="text" name="examples" class="form-input" maxlength="200"></div>
              <div class="flex items-end"><label class="flex items-center gap-1 text-sm cursor-pointer"><input type="checkbox" name="is_hazardous" value="1"> ⚠️ Hazardous</label></div>
            </div>
            <div class="flex justify-end"><button type="submit" class="btn-primary text-sm">Add</button></div>
          </form>
          <div class="card p-0 overflow-x-auto">
            <?php if (empty($items)): ?>
              <div class="p-8 text-center text-muted">No items yet.</div>
            <?php else: ?>
              <table class="table-brand">
                <thead><tr><th>Name</th><th>Category</th><th>Order</th><th>Hazardous</th><th><span class="sr-only">Delete</span></th></tr></thead>
                <tbody>
                  <?php foreach ($items as $it): ?>
                    <tr>
                      <td><?= e($it['name'] ?? $it['item_name'] ?? '') ?></td>
                      <td class="text-xs text-muted"><?= e($it['category_name'] ?? '—') ?></td>
                      <td class="text-sm"><?= (int)($it['sort_order'] ?? 0) ?></td>
                      <td class="text-center"><?= !empty($it['is_hazardous']) ? '⚠️' : '' ?></td>
                      <td class="text-end">
                        <form method="POST" action="/sorting-guide/manage/<?= (int)$it['id'] ?>/delete" class="inline">
                          <?= csrf_field() ?>
                          <button class="text-xs text-red-600 hover:underline" data-confirm="Delete?">Del</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>
        </div>
        <?php
        $content = ob_get_clean();
        return $res->view('layouts/app', compact('content','locale','isRtl','tenant','user','gate') + ['title'=>'Sorting Guide']);
    });

    $r->post('/sorting-guide/manage', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $itemName = mb_substr(trim((string)$req->input('name','')),0,200);
        $description = mb_substr(trim((string)$req->input('description','')),0,1000);
        $tips = mb_substr(trim((string)$req->input('tips','')),0,300);
        $examples = mb_substr(trim((string)$req->input('examples','')),0,300);
        $translations = [];
        if ($itemName || $description || $tips || $examples) {
            $translations['en'] = array_filter([
                'name' => $itemName,
                'description' => $description,
                'tips' => $tips ?: null,
                'examples' => $examples ?: null,
            ], fn($v) => $v !== null && $v !== '');
        }

        $db->insert(
            "INSERT INTO sorting_guide_items
                (tenant_id, locale_code, waste_category_id, item_name, translations, synonyms, pictogram_key, how_to_dispose, is_recyclable, is_hazardous, sort_order, is_active, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,0,?,?,1,NOW(),NOW())",
            [
                $tenantId,
                'en',
                $req->input('waste_category_id') ? (int)$req->input('waste_category_id') : null,
                $itemName ?: 'Item',
                $translations ? json_encode($translations) : null,
                $examples ? json_encode(array_values(array_filter(array_map('trim', preg_split('/[,;\n]+/', $examples) ?: [])))) : null,
                null,
                $description ?: ($tips ?: 'Not specified'),
                $req->bool('is_hazardous', false) ? 1 : 0,
                (int)$req->input('sort_order',0),
            ]
        );
        \App\Core\Session::flash('success','Item added.');
        return $res->redirect('/sorting-guide/manage');
    });

    $r->post('/sorting-guide/manage/{id}/delete', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        \App\Core\Database::getInstance()->statement(
            "DELETE FROM sorting_guide_items WHERE id=? AND tenant_id=?",
            [(int)$req->route('id'), $req->get('tenant')->id()]
        );
        \App\Core\Session::flash('success','Item deleted.');
        return $res->redirect('/sorting-guide/manage');
    });

    // FAQ management
    $r->get('/faq/manage', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $faqs     = \App\Core\Database::getInstance()->select(
            "SELECT * FROM faqs WHERE tenant_id=? ORDER BY sort_order ASC, id ASC", [$tenantId]
        );
        ob_start();
        $gate=$req->get('gate'); $locale=$req->get('locale','en'); $isRtl=$req->get('is_rtl',false);
        $tenant=$req->get('tenant'); $user=$req->get('user');
        ?>
        <div class="space-y-4">
          <div class="flex items-center justify-between flex-wrap gap-4">
            <h2 class="text-xl font-bold text-brand-800">FAQ Management</h2>
            <a href="/faq" target="_blank" class="btn-secondary text-sm">Preview ↗</a>
          </div>
          <form method="POST" action="/faq/manage" class="card space-y-3">
            <?= csrf_field() ?>
            <h3 class="font-semibold text-sm">Add FAQ</h3>
            <div class="grid grid-cols-2 gap-3">
              <div><label class="form-label text-xs">Question (EN) *</label><input type="text" name="question" class="form-input" required></div>
              <div><label class="form-label text-xs">Category</label><input type="text" name="category" class="form-input" placeholder="General" maxlength="80"></div>
              <div class="col-span-2"><label class="form-label text-xs">Answer (EN) *</label><textarea name="answer" rows="3" class="form-input" required></textarea></div>
              <div><label class="form-label text-xs">Sort Order</label><input type="number" name="sort_order" class="form-input" value="0"></div>
              <div class="flex items-end justify-end"><button type="submit" class="btn-primary text-sm">Add</button></div>
            </div>
          </form>
          <div class="card p-0 overflow-x-auto">
            <?php if (empty($faqs)): ?>
              <div class="p-8 text-center text-muted">No FAQs yet.</div>
            <?php else: ?>
              <table class="table-brand">
                <thead><tr><th>Category</th><th>Question</th><th>Order</th><th><span class="sr-only">Delete</span></th></tr></thead>
                <tbody>
                  <?php foreach ($faqs as $faq): ?>
                    <tr>
                      <td class="text-xs text-muted"><?= e($faq['category'] ?? 'General') ?></td>
                      <td class="text-sm"><?= e(mb_strimwidth($faq['question'],0,80,'…')) ?></td>
                      <td class="text-sm"><?= (int)$faq['sort_order'] ?></td>
                      <td class="text-end">
                        <form method="POST" action="/faq/manage/<?= (int)$faq['id'] ?>/delete" class="inline">
                          <?= csrf_field() ?>
                          <button class="text-xs text-red-600 hover:underline" data-confirm="Delete?">Del</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>
        </div>
        <?php
        $content = ob_get_clean();
        return $res->view('layouts/app', compact('content','locale','isRtl','tenant','user','gate') + ['title'=>'FAQ Management']);
    });

    $r->post('/faq/manage', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $question = mb_substr(trim((string)$req->input('question','')),0,500);
        $answer   = trim((string)$req->input('answer',''));
        $category = mb_substr(trim((string)$req->input('category','General')),0,80);
        $translations = [];
        if ($question || $answer) {
            $translations['en'] = array_filter([
                'question' => $question,
                'answer' => $answer,
            ], fn($v) => $v !== null && $v !== '');
        }

        \App\Core\Database::getInstance()->insert(
            "INSERT INTO faqs (tenant_id,locale_code,question,answer,translations,category,sort_order,is_active,created_at,updated_at)
             VALUES (?,?,?,?,?,?,?,1,NOW(),NOW())",
            [
                $tenantId,
                'en',
                $question,
                $answer,
                $translations ? json_encode($translations) : null,
                $category,
                (int)$req->input('sort_order',0),
            ]
        );
        \App\Core\Session::flash('success','FAQ added.');
        return $res->redirect('/faq/manage');
    });

    $r->post('/faq/manage/{id}/delete', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        \App\Core\Database::getInstance()->statement(
            "DELETE FROM faqs WHERE id=? AND tenant_id=?",
            [(int)$req->route('id'), $req->get('tenant')->id()]
        );
        \App\Core\Session::flash('success','FAQ deleted.');
        return $res->redirect('/faq/manage');
    });

    // ── Admin dumping reports view ─────────────────────────────────────────────
    $r->get('/dumping-reports', function ($req, $res) {
        $req->get('gate')?->authorize('settings.view');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $page     = max(1,(int)$req->input('page',1)); $perPage = 30;
        $total    = (int)$db->scalar("SELECT COUNT(*) FROM dumping_reports WHERE tenant_id=?",[$tenantId]);
        $rows     = $db->select(
            "SELECT * FROM dumping_reports WHERE tenant_id=? ORDER BY created_at DESC LIMIT ? OFFSET ?",
            [$tenantId,$perPage,($page-1)*$perPage]
        );
        ob_start();
        $gate=$req->get('gate'); $locale=$req->get('locale','en'); $isRtl=$req->get('is_rtl',false);
        $tenant=$req->get('tenant'); $user=$req->get('user');
        $lastPage=(int)ceil($total/$perPage)?:1;
        $statusColors=['reported'=>'badge-warning','investigating'=>'badge-info','resolved'=>'badge-success','dismissed'=>'badge-neutral'];
        ?>
        <div class="space-y-4">
          <h2 class="text-xl font-bold text-brand-800">Dumping Reports</h2>
          <div class="card p-0 overflow-x-auto">
            <?php if (empty($rows)): ?>
              <div class="p-8 text-center text-muted"><span class="text-4xl" aria-hidden="true">🗑️</span><p class="mt-2">No reports yet.</p></div>
            <?php else: ?>
              <table class="table-brand">
                <thead><tr><th>Ref</th><th>Landmark</th><th>Description</th><th>Phone</th><th>Status</th><th>Reported</th><th><span class="sr-only">Update</span></th></tr></thead>
                <tbody>
                  <?php foreach ($rows as $r): ?>
                    <tr>
                      <td class="font-mono text-xs"><?= e($r['reference']) ?></td>
                      <td class="text-sm"><?= e(mb_strimwidth($r['landmark']??'',0,40,'…')) ?></td>
                      <td class="text-sm max-w-xs"><span class="truncate block" title="<?= e($r['description']??'') ?>"><?= e(mb_strimwidth($r['description']??'',0,60,'…')) ?></span></td>
                      <td class="font-mono text-xs"><?= e($r['reported_by_phone']??'—') ?></td>
                      <td><span class="badge <?= $statusColors[$r['status']]??'badge-neutral' ?> text-xs"><?= e(ucfirst($r['status'])) ?></span></td>
                      <td class="text-xs text-muted"><?= e(substr($r['created_at'],0,10)) ?></td>
                      <td>
                        <form method="POST" action="/dumping-reports/<?= (int)$r['id'] ?>/status" class="flex gap-1">
                          <?= csrf_field() ?>
                          <select name="status" class="form-input text-xs py-0.5 px-1">
                            <?php foreach (['reported','investigating','resolved','dismissed'] as $s): ?>
                              <option value="<?= e($s) ?>" <?= $r['status']===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
                            <?php endforeach; ?>
                          </select>
                          <button type="submit" class="btn-secondary text-xs py-0.5">Save</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
              <?php if ($lastPage>1): ?>
                <div class="px-4 py-3 border-t border-surface flex gap-1 justify-end flex-wrap">
                  <?php for($p=max(1,$page-2);$p<=min($lastPage,$page+2);$p++): ?>
                    <a href="?page=<?= $p ?>" class="px-3 py-1 rounded border <?= $p===$page?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
                  <?php endfor; ?>
                </div>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
        <?php
        $content = ob_get_clean();
        return $res->view('layouts/app', compact('content','locale','isRtl','tenant','user','gate') + ['title'=>'Dumping Reports']);
    });

    $r->post('/dumping-reports/{id}/status', function ($req, $res) {
        $req->get('gate')?->authorize('settings.view');
        $allowed = ['reported','investigating','resolved','dismissed'];
        $status  = $req->input('status','reported');
        if (!in_array($status, $allowed)) $status = 'reported';
        \App\Core\Database::getInstance()->statement(
            "UPDATE dumping_reports SET status=?, updated_at=NOW() WHERE id=? AND tenant_id=?",
            [$status, (int)$req->route('id'), $req->get('tenant')->id()]
        );
        \App\Core\Session::flash('success','Status updated.');
        return $res->redirect('/dumping-reports');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 9: TAX INVOICES, PERMITS, LEVIES, SETTINGS
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // ── Tax invoice queue ─────────────────────────────────────────────────────
    $r->get('/tax-invoices', function ($req, $res) {
        $req->get('gate')?->authorize('settings.view');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $logger   = \App\Core\Logger::getInstance();
        $service  = new \App\Services\TaxInvoiceService($db, $logger);
        $filters  = $req->only(['status']);
        $page     = max(1, (int)$req->input('page', 1));
        $result   = $service->queuePage($tenantId, $filters, $page);
        ob_start();
        $gate=$req->get('gate'); $locale=$req->get('locale','en');
        $isRtl=$req->get('is_rtl',false); $tenant=$req->get('tenant'); $user=$req->get('user');
        extract(compact('result','filters','gate'));
        include base_path('app/Views/admin/tax_invoices/index.php');
        $content = ob_get_clean();
        return $res->view('layouts/app', ['title'=>'eTIMS Queue','content'=>$content,'locale'=>$locale,'isRtl'=>$isRtl,'tenant'=>$tenant,'user'=>$user,'gate'=>$gate]);
    });

    $r->post('/tax-invoices/process', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $logger   = \App\Core\Logger::getInstance();
        $result   = (new \App\Services\TaxInvoiceService($db, $logger))->processBatch($tenantId, 50);
        \App\Core\Session::flash('success', "Processed: {$result['submitted']} submitted, {$result['failed']} failed.");
        return $res->redirect('/tax-invoices');
    });

    $r->post('/tax-invoices/poll', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $logger   = \App\Core\Logger::getInstance();
        $result   = (new \App\Services\TaxInvoiceService($db, $logger))->pollPending($tenantId, 100);
        \App\Core\Session::flash('info', "Poll: {$result['confirmed']} confirmed, {$result['rejected']} rejected.");
        return $res->redirect('/tax-invoices');
    });

    $r->post('/tax-invoices/{id}/retry', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $id       = (int)$req->route('id');
        $db       = \App\Core\Database::getInstance();
        $logger   = \App\Core\Logger::getInstance();
        $ok       = (new \App\Services\TaxInvoiceService($db, $logger))->retryRow($id, $tenantId);
        \App\Core\Session::flash($ok ? 'success' : 'error', $ok ? 'Retried and submitted.' : 'Retry failed — check credentials.');
        return $res->redirect('/tax-invoices');
    });

    $r->post('/invoices/{id}/enqueue-tax', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $id       = (int)$req->route('id');
        $db       = \App\Core\Database::getInstance();
        $logger   = \App\Core\Logger::getInstance();
        $qId      = (new \App\Services\TaxInvoiceService($db, $logger))->enqueue($id, $tenantId);
        \App\Core\Session::flash('success', 'Invoice queued for eTIMS submission (queue #' . $qId . ').');
        return $res->redirect("/invoices/{$id}");
    });

    // ── Permits ───────────────────────────────────────────────────────────────
    $r->get ('/permits',               'Admin\PermitController@index');
    $r->get ('/permits/create',        'Admin\PermitController@create');
    $r->post('/permits',               'Admin\PermitController@store');
    $r->get ('/permits/{id}',          'Admin\PermitController@show');
    $r->get ('/permits/{id}/edit',     'Admin\PermitController@edit');
    $r->put ('/permits/{id}',          'Admin\PermitController@update');
    $r->post('/permits/{id}',          'Admin\PermitController@update');    // _method=PUT
    $r->post('/permits/{id}/renew',    'Admin\PermitController@renew');
    $r->delete('/permits/{id}',        'Admin\PermitController@destroy');
    $r->post('/permits/{id}/delete',   'Admin\PermitController@destroy');

    // ── County levies ─────────────────────────────────────────────────────────
    $r->get ('/levies',                    'Admin\CountyLevyController@index');
    $r->post('/levies',                    'Admin\CountyLevyController@storeRule');
    $r->delete('/levies/{id}',             'Admin\CountyLevyController@deleteRule');
    $r->post('/levies/{id}/delete',        'Admin\CountyLevyController@deleteRule');
    $r->get ('/levies/report',             'Admin\CountyLevyController@report');
    $r->post('/levies/recalculate',        'Admin\CountyLevyController@recalculate');

    // ── Settings ──────────────────────────────────────────────────────────────
    $r->get ('/settings',                  'Admin\SettingsController@show');
    $r->post('/settings',                  'Admin\SettingsController@save');
    $r->post('/settings/theme',            'Admin\SettingsController@updateTheme');
    $r->post('/settings/logo',             'Admin\SettingsController@uploadLogo');

    // ── Feature flags (quick toggles) ─────────────────────────────────────────
    $r->post('/settings/feature-flags/{flag}', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $flag     = preg_replace('/[^a-z0-9_]/', '', $req->route('flag') ?? '');
        $enabled  = (int)(bool)$req->input('enabled', 0);
        if (!$flag) return $res->status(422)->json(['error' => 'Invalid flag']);
        \App\Core\Database::getInstance()->statement(
            "INSERT INTO feature_flags (tenant_id, flag, enabled, updated_at)
             VALUES (?,?,?,NOW())
             ON DUPLICATE KEY UPDATE enabled=VALUES(enabled), updated_at=NOW()",
            [$tenantId, $flag, $enabled]
        );
        if ($req->expectsJson()) return $res->json(['enabled' => $enabled]);
        \App\Core\Session::flash('success', "Feature flag '{$flag}' " . ($enabled ? 'enabled' : 'disabled') . '.');
        return $res->redirect('/settings?tab=integrations');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 10: DASHBOARD & REPORTS
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // ── Dashboard (replaces Phase 3+ placeholder in web.php dashboard) ──────
    $r->get('/dashboard', 'Admin\DashboardController@index');
    $r->get('/search', 'Admin\SearchController@index');

    // ── Reports ───────────────────────────────────────────────────────────────
    $r->get('/reports',                     'Admin\ReportController@index');
    $r->get('/reports/revenue',             'Admin\ReportController@revenue');
    $r->get('/reports/collections',         'Admin\ReportController@collections');
    $r->get('/reports/aging',               'Admin\ReportController@aging');
    $r->get('/reports/waste',               'Admin\ReportController@waste');
    $r->get('/reports/routes',              'Admin\ReportController@routes');

    // CSV export aliases (same controller methods handle ?export=csv)
    $r->get('/reports/revenue/export',      fn($req,$res) => $res->redirect('/reports/revenue?export=csv&from='.$req->input('from','').'&to='.$req->input('to','')));
    $r->get('/reports/collections/export',  fn($req,$res) => $res->redirect('/reports/collections?export=csv&from='.$req->input('from','').'&to='.$req->input('to','')));
    $r->get('/reports/aging/export',        fn($req,$res) => $res->redirect('/reports/aging?export=csv'));
    $r->get('/reports/waste/export',        fn($req,$res) => $res->redirect('/reports/waste?export=csv&from='.$req->input('from','').'&to='.$req->input('to','')));
    $r->get('/reports/routes/export',       fn($req,$res) => $res->redirect('/reports/routes?export=csv&from='.$req->input('from','').'&to='.$req->input('to','')));
});

// ── Chart data API (auth required, no CSRF needed — GET only) ────────────────
$router->group(['middleware' => ['tenant', 'locale', 'auth']], function (Router $r) {

    $r->get('/api/v1/charts/revenue', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $days     = min(90, max(7, (int)$req->input('days', 30)));
        $db       = \App\Core\Database::getInstance();
        $svc      = new \App\Services\ReportService($db);
        $data     = $svc->dailyRevenue($tenantId, $days);
        return $res->json([
            'labels' => array_column($data, 'date'),
            'values' => array_map(fn($r) => (int)$r['amount_minor'], $data),
        ]);
    });

    $r->get('/api/v1/charts/collections', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $days     = min(90, max(7, (int)$req->input('days', 30)));
        $db       = \App\Core\Database::getInstance();
        $svc      = new \App\Services\ReportService($db);
        $data     = $svc->dailyCollections($tenantId, $days);
        return $res->json([
            'labels' => array_column($data, 'date'),
            'values' => array_map(fn($r) => (int)$r['count'], $data),
        ]);
    });

    $r->get('/api/v1/charts/waste', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $from     = $req->input('from', date('Y-m-01'));
        $to       = $req->input('to',   date('Y-m-d'));
        $db       = \App\Core\Database::getInstance();
        $svc      = new \App\Services\ReportService($db);
        $data     = $svc->monthlyWaste($tenantId, $from, $to);
        return $res->json([
            'labels' => array_column($data, 'month'),
            'values' => array_map(fn($r) => round((float)$r['total_kg'], 1), $data),
        ]);
    });

    // KPI summary endpoint for dashboard refresh (AJAX polling)
    $r->get('/api/v1/kpi', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $currency = $req->get('tenant')->currencyCode();

        $revenue = (int)$db->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM payments
             WHERE tenant_id=? AND status='completed'
               AND YEAR(received_at)=YEAR(CURDATE()) AND MONTH(received_at)=MONTH(CURDATE())",
            [$tenantId]
        );
        $outstanding = (int)$db->scalar(
            "SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices
             WHERE tenant_id=? AND status IN ('sent','partially_paid','overdue') AND deleted_at IS NULL",
            [$tenantId]
        );
        $collectionsToday = (int)$db->scalar(
            "SELECT COUNT(*) FROM collection_tasks
             WHERE tenant_id=? AND DATE(collected_at)=CURDATE() AND status='completed'",
            [$tenantId]
        );
        $openTickets = (int)$db->scalar(
            "SELECT COUNT(*) FROM tickets WHERE tenant_id=? AND status NOT IN ('resolved','closed')",
            [$tenantId]
        );

        return $res->json(compact('revenue','outstanding','collectionsToday','openTickets','currency'));
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 11: API TOKENS + WEBHOOKS ADMIN UI
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // ── API Tokens ────────────────────────────────────────────────────────────
    $r->get ('/api-tokens',                         'Admin\ApiTokenController@index');
    $r->post('/api-tokens',                         'Admin\ApiTokenController@store');
    $r->post('/api-tokens/{id}/revoke',             'Admin\ApiTokenController@revoke');

    // ── Webhooks ──────────────────────────────────────────────────────────────
    $r->get ('/webhooks',                                       'Admin\WebhookController@index');
    $r->post('/webhooks',                                       'Admin\WebhookController@store');
    $r->put ('/webhooks/{id}',                                  'Admin\WebhookController@update');
    $r->post('/webhooks/{id}',                                  'Admin\WebhookController@update');  // _method=PUT
    $r->post('/webhooks/{id}/rotate-secret',                    'Admin\WebhookController@rotateSecret');
    $r->delete('/webhooks/{id}',                                'Admin\WebhookController@destroy');
    $r->post('/webhooks/{id}/delete',                           'Admin\WebhookController@destroy');
    $r->get ('/webhooks/{id}/deliveries',                       'Admin\WebhookController@deliveries');
    $r->post('/webhooks/{id}/deliveries/{delivery_id}/retry',   'Admin\WebhookController@retryDelivery');

    // ── Webhook delivery batch run (admin cron-equivalent UI action) ──────────
    $r->post('/webhooks/deliver', function ($req, $res) {
        $req->get('gate')?->authorize('api_tokens.manage');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $svc      = new \App\Services\WebhookService($db);
        $result   = $svc->deliverPending($tenantId, 100);
        \App\Core\Session::flash('success', "Delivered: {$result['delivered']}, Failed: {$result['failed']}");
        return $res->redirect('/webhooks');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 12: CUSTOMER PORTAL
// ═════════════════════════════════════════════════════════════════════════════

// ── Portal auth (no session required) ────────────────────────────────────────
$router->group(['middleware' => ['tenant', 'locale', 'csrf']], function (Router $r) {

    $r->get ('/portal/login',               'Customer\CustomerPortalAuthController@showLogin');
    $r->post('/portal/auth/request-otp',    'Customer\CustomerPortalAuthController@requestOtp');
    $r->post('/portal/auth/login',          'Customer\CustomerPortalAuthController@loginWithPassword');

    $r->get ('/portal/auth/verify',         function ($req, $res) {
        // Show OTP entry if session has phone set, else redirect to login
        if (!\App\Core\Session::get('portal_otp_phone')) return $res->redirect('/portal/login');
        $phone = \App\Core\Session::get('portal_otp_phone');
        ob_start();
        $locale=$req->get('locale','en'); $isRtl=$req->get('is_rtl',false); $tenant=$req->get('tenant');
        $title='Enter Verification Code'; $errors=[];
        include base_path('app/Views/portal/auth/otp.php');
        $content=ob_get_clean();
        return $res->view('layouts/portal', compact('content','locale','isRtl','tenant','title') + ['customer'=>null]);
    });
    $r->post('/portal/auth/verify-otp',     'Customer\CustomerPortalAuthController@verifyOtp');

    $r->get ('/portal/register',            'Customer\CustomerPortalAuthController@showRegister');
    $r->post('/portal/register',            'Customer\CustomerPortalAuthController@register');

    $r->post('/portal/logout',              'Customer\CustomerPortalAuthController@logout');
    $r->get ('/portal/logout',              'Customer\CustomerPortalAuthController@logout');

    // Root portal redirect
    $r->get('/portal', function ($req, $res) {
        if (!\App\Core\Session::get('portal_customer_id')) return $res->redirect('/portal/login');
        return (new \App\Controllers\Customer\CustomerPortalController())->dashboard($req, $res);
    });
});

// ── Portal authenticated routes ───────────────────────────────────────────────
// AuthorizationException('portal_login_required') is caught in Application error handler
// and redirects to /portal/login.
$router->group(['middleware' => ['tenant', 'locale', 'csrf']], function (Router $r) {

    // Dashboard
    $r->get('/portal/dashboard',                    'Customer\CustomerPortalController@dashboard');

    // Invoices
    $r->get('/portal/invoices',                     'Customer\CustomerPortalController@invoices');
    $r->get('/portal/invoices/{id}',                'Customer\CustomerPortalController@invoiceShow');
    $r->post('/portal/invoices/{id}/pay',           'Customer\CustomerPortalController@initiatePayment');

    // Payments
    $r->get('/portal/payments',                     'Customer\CustomerPortalController@payments');
    $r->get('/portal/rewards',                      'Customer\CustomerPortalController@rewards');
    $r->post('/portal/rewards/{id}/redeem',         'Customer\CustomerPortalController@redeemReward');

    // Tickets
    $r->get('/portal/tickets',                      'Customer\CustomerPortalController@tickets');
    $r->post('/portal/tickets',                     'Customer\CustomerPortalController@openTicket');
    $r->get('/portal/tickets/{id}',                 'Customer\CustomerPortalController@ticketShow');
    $r->post('/portal/tickets/{id}/reply',          'Customer\CustomerPortalController@ticketReply');

    // Profile
    $r->get('/portal/profile',                      'Customer\CustomerPortalController@profile');
    $r->post('/portal/profile',                     'Customer\CustomerPortalController@updateProfile');

    // Pickups
    $r->get('/portal/pickups',                      'Customer\PortalPickupController@index');
    $r->post('/portal/pickups',                     'Customer\PortalPickupController@store');
    $r->post('/portal/pickups/missed',              'Customer\PortalPickupController@reportMissed');
    $r->post('/portal/pickups/{id}/cancel',         'Customer\PortalPickupController@cancel');
});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 13: IoT ADMIN UI
// All routes feature-flag gated via FeatureFlagMiddleware in the controller.
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // ── Devices ───────────────────────────────────────────────────────────────
    $r->get ('/iot/devices',                        'Admin\IoTController@devices');
    $r->post('/iot/devices',                        'Admin\IoTController@registerDevice');
    $r->get ('/iot/devices/{id}',                   'Admin\IoTController@showDevice');
    $r->get ('/iot/devices/{id}/chart',             'Admin\IoTController@chartData');
    $r->post('/iot/devices/{id}/status',            'Admin\IoTController@updateDeviceStatus');
    $r->post('/iot/devices/{id}/command',           'Admin\IoTController@sendCommand');

    // ── Alerts ────────────────────────────────────────────────────────────────
    $r->get ('/iot/alerts',                         'Admin\IoTController@alerts');
    $r->post('/iot/alerts/{id}/acknowledge',        'Admin\IoTController@acknowledgeAlert');
    $r->post('/iot/alerts/{id}/resolve',            'Admin\IoTController@resolveAlert');

    // ── Alert rules ───────────────────────────────────────────────────────────
    $r->get ('/iot/alert-rules',                    'Admin\IoTController@alertRules');
    $r->post('/iot/alert-rules',                    'Admin\IoTController@storeAlertRule');
    $r->post('/iot/alert-rules/{id}/delete',        'Admin\IoTController@deleteAlertRule');
    $r->delete('/iot/alert-rules/{id}',             'Admin\IoTController@deleteAlertRule');

    // ── Firmware ──────────────────────────────────────────────────────────────
    $r->get ('/iot/firmware',                       'Admin\IoTController@firmware');
    $r->post('/iot/firmware',                       'Admin\IoTController@storeFirmware');

    // ── Dead letters ──────────────────────────────────────────────────────────
    $r->get ('/iot/dead-letters',                   'Admin\IoTController@deadLetters');
    $r->post('/iot/dead-letters/{id}/retry',        'Admin\IoTController@retryDeadLetter');

    // ── Manual roll-up ────────────────────────────────────────────────────────
    $r->post('/iot/rollup',                         'Admin\IoTController@triggerRollup');
});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 14: AUDIT LOG, PRIVACY, CRON UI
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // ── Audit log ─────────────────────────────────────────────────────────────
    $r->get('/audit-log', 'Admin\AuditLogController@index');

    // ── Privacy & data requests ───────────────────────────────────────────────
    $r->get ('/privacy',                                    'Admin\PrivacyController@index');
    $r->get ('/privacy/requests',                            'Admin\PrivacyController@index');
    $r->post('/privacy/requests',                           'Admin\PrivacyController@submitRequest');
    $r->get ('/privacy/customers/{customer_id}/export',     'Admin\PrivacyController@export');
    $r->post('/privacy/customers/{customer_id}/erase',      'Admin\PrivacyController@erase');

    // ── Cron status page (admin UI to see last run times + manual trigger) ────
    $r->get('/system/cron', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();

        $locks = $db->select(
            "SELECT `key`, `value` AS last_run, updated_at FROM settings WHERE `key` LIKE 'cron_lock_%' ORDER BY `key`",
            []
        );

        ob_start();
        $gate=$req->get('gate'); $locale=$req->get('locale','en');
        $isRtl=$req->get('is_rtl',false); $tenant=$req->get('tenant'); $user=$req->get('user');
        ?>
        <div class="space-y-4">
          <h2 class="text-xl font-bold text-brand-800">Cron Status</h2>
          <p class="text-sm text-muted">
            Schedule: <code>* * * * * php <?= e(base_path('bin/cron.php')) ?> all >> /var/log/wms-cron.log 2>&1</code>
          </p>

          <div class="card p-0 overflow-x-auto">
            <?php if (empty($locks)): ?>
              <div class="p-8 text-center text-muted">Cron has not run yet.</div>
            <?php else: ?>
              <table class="table-brand">
                <thead><tr><th>Job</th><th>Last Run</th><th>Age</th></tr></thead>
                <tbody>
                  <?php foreach ($locks as $lock): ?>
                    <?php
                    $job = str_replace('cron_lock_', '', $lock['key']);
                    $lastRun = $lock['updated_at'];
                    $minutes = $lastRun ? round((time() - strtotime($lastRun)) / 60) : null;
                    ?>
                    <tr>
                      <td class="font-mono text-sm"><?= e($job) ?></td>
                      <td class="text-xs text-muted"><?= e(substr($lastRun ?? '—', 0, 19)) ?></td>
                      <td class="text-xs <?= $minutes > 120 ? 'text-orange-600' : 'text-muted' ?>">
                        <?= $minutes !== null ? number_format($minutes) . ' min ago' : '—' ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>

          <form method="POST" action="/system/cron/run">
            <?= csrf_field() ?>
            <div class="flex gap-3 items-center flex-wrap">
              <select name="job" class="form-input">
                <?php foreach (['all','notifications','webhooks','invoices','dunning','schedules',
                                'scoring','iot_rollup','tax_invoices','permit_alerts','cleanup'] as $j): ?>
                  <option value="<?= e($j) ?>"><?= e(ucfirst($j)) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn-warning text-sm"
                      data-confirm="Run this cron job now?">▶ Run Job</button>
              <p class="text-xs text-muted">⚠️ Manual run bypasses frequency locks.</p>
            </div>
          </form>
        </div>
        <?php
        $content = ob_get_clean();
        return $res->view('layouts/app', compact('content','locale','isRtl','tenant','user','gate') + ['title'=>'Cron Status']);
    });

    $r->post('/system/cron/run', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $job = preg_replace('/[^a-z_]/', '', (string)$req->input('job', 'all'));

        $db     = \App\Core\Database::getInstance();
        $logger = \App\Core\Logger::getInstance();
        $runner = new \App\Services\CronRunner($db, $logger, base_path());

        try {
            $runner->run($job);
            \App\Core\Session::flash('success', "Job '{$job}' completed.");
        } catch (\Throwable $e) {
            \App\Core\Session::flash('error', "Job '{$job}' failed: " . $e->getMessage());
        }

        return $res->redirect('/system/cron');
    });

    // ── Notification queue management (admin) ─────────────────────────────────
    $r->post('/system/notifications/flush', function ($req, $res) {
        $req->get('gate')?->authorize('settings.manage');
        $tenantId   = $req->get('tenant')->id();
        $dispatcher = new \App\Services\NotificationDispatcher(
            \App\Core\Database::getInstance(), $tenantId
        );
        $result = $dispatcher->processQueue(100);
        \App\Core\Session::flash('success', "Flushed: {$result['sent']} sent, {$result['failed']} failed, {$result['skipped']} skipped.");
        return $res->redirect('/settings?tab=notifications');
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// REMAINING ROUTES: Translation Manager, Aggregation, Custody, EPR,
//                  County, Platform, Low-data toggle
// ═════════════════════════════════════════════════════════════════════════════

// ── Low-data toggle ───────────────────────────────────────────────────────────
// GET ?low_data=1 is handled by LowDataMiddleware on every request.
// This explicit route lets users set it from a link without reloading the page.
$router->get('/low-data/toggle', function ($req, $res) {
    $current = (bool)($req->get('low_data', false));
    $new     = $current ? '0' : '1';
    setcookie('low_data', $new, time() + 86400 * 30, '/', '', false, false);
    $back = $req->header('Referer') ?: '/';
    return $res->redirect($back);
});

$router->group(['middleware' => ['tenant', 'locale', 'auth', 'csrf', 'rbac']], function (Router $r) {

    // ── Translations ──────────────────────────────────────────────────────────
    $r->get ('/translations',                       'Admin\TranslationController@index');
    $r->get ('/translations/strings',               'Admin\TranslationController@strings');
    $r->post('/translations/save',                  'Admin\TranslationController@save');
    $r->post('/translations/bulk-approve',          'Admin\TranslationController@bulkApprove');
    $r->post('/translations/import',                'Admin\TranslationController@importFile');
    $r->get ('/translations/missing',               'Admin\TranslationController@missingLog');
    $r->get ('/translations/glossary',              'Admin\TranslationController@glossary');
    $r->post('/translations/glossary/store',        'Admin\TranslationController@storeGlossaryTerm');

    // ── Aggregation centres ───────────────────────────────────────────────────
    $r->get ('/aggregation',                        'Admin\AggregationController@index');
    $r->get ('/aggregation/create',                 'Admin\AggregationController@create');
    $r->post('/aggregation',                        'Admin\AggregationController@store');
    $r->get ('/aggregation/buybacks',               'Admin\AggregationController@buybacks');
    $r->get ('/aggregation/{id}',                   'Admin\AggregationController@show');
    $r->get ('/aggregation/{id}/edit',              'Admin\AggregationController@edit');
    $r->put ('/aggregation/{id}',                   'Admin\AggregationController@update');
    $r->post('/aggregation/{id}',                   'Admin\AggregationController@update');
    $r->post('/aggregation/{id}/prices',            'Admin\AggregationController@storePrice');
    $r->post('/aggregation/{id}/buybacks',          'Admin\AggregationController@storeBuyback');

    // ── Chain of Custody ──────────────────────────────────────────────────────
    $r->get ('/custody',                            'Admin\CustodyController@index');
    $r->get ('/custody/create',                     'Admin\CustodyController@create');
    $r->post('/custody',                            'Admin\CustodyController@store');
    $r->get ('/custody/chain/{manifest}',           'Admin\CustodyController@chain');
    $r->get ('/custody/manifest/{manifest}',        'Admin\CustodyController@manifest');
    $r->post('/custody/{id}/confirm',               'Admin\CustodyController@confirm');
    $r->post('/custody/{id}/dispose',               'Admin\CustodyController@dispose');

    // ── EPR ───────────────────────────────────────────────────────────────────
    $r->get ('/epr',                                'Admin\EprController@index');
    $r->get ('/epr/producers',                      'Admin\EprController@producers');
    $r->get ('/epr/producers/create',               'Admin\EprController@createProducer');
    $r->post('/epr/producers',                      'Admin\EprController@storeProducer');
    $r->get ('/epr/producers/{id}',                 'Admin\EprController@showProducer');
    $r->get ('/epr/producers/{id}/edit',            'Admin\EprController@editProducer');
    $r->put ('/epr/producers/{id}',                 'Admin\EprController@updateProducer');
    $r->post('/epr/producers/{id}',                 'Admin\EprController@updateProducer');
    $r->get ('/epr/reports',                        'Admin\EprController@reports');
    $r->get ('/epr/reports/create',                 'Admin\EprController@createReport');
    $r->post('/epr/reports',                        'Admin\EprController@storeReport');
    $r->get ('/epr/reports/{id}',                   'Admin\EprController@showReport');
    $r->post('/epr/reports/{id}/submit',            'Admin\EprController@submitReport');
    $r->post('/epr/reports/{id}/verify',            'Admin\EprController@verifyReport');
    $r->post('/epr/reports/{id}/certificate',       'Admin\EprController@issueCertificate');

    // ── County mode ───────────────────────────────────────────────────────────
    $r->get('/county/dashboard',  'Admin\CountyModeController@dashboard');
    $r->get('/county/operators',  'Admin\CountyModeController@operators');
    $r->get('/county/compliance', 'Admin\CountyModeController@compliance');

    // ── Platform super-admin ──────────────────────────────────────────────────
    $r->get ('/platform/dashboard',                          'Admin\PlatformController@dashboard');
    $r->get ('/platform/billing',                            'Admin\PlatformController@billing');
    $r->post('/platform/billing/subscription',                'Admin\PlatformController@saveSubscription');
    $r->post('/platform/billing/invoices/{id}/paid',          'Admin\PlatformController@markPlatformInvoicePaid');
    $r->get ('/platform/tenants',                            'Admin\PlatformController@tenants');
    $r->post('/platform/tenants/{id}/status',                'Admin\PlatformController@setTenantStatus');
    $r->post('/platform/tenants/{id}/impersonate',           'Admin\PlatformController@impersonate');
    $r->get ('/platform/impersonate/stop',                   'Admin\PlatformController@stopImpersonation');
    $r->post('/platform/impersonate/stop',                   'Admin\PlatformController@stopImpersonation');
    $r->get ('/platform/feature-flags',                      'Admin\PlatformController@featureFlags');
    $r->post('/platform/feature-flags',                      'Admin\PlatformController@setGlobalFlag');
    $r->get ('/platform/health',                             'Admin\PlatformController@health');
});

// ── Sidebar nav additions ─────────────────────────────────────────────────────
// nav keys added to lang/en/common.php separately; sidebar items
// are injected into the existing sidebar.php via the common key mechanism.
