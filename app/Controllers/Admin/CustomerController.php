<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Helpers\MsisdnHelper;
use App\Models\CustomerModel;
use App\Services\Validator;

/**
 * CustomerController — CRUD, search, CSV import/export.
 * All actions tenant-scoped. Authorization checked via Gate.
 */
class CustomerController
{
    // ── List ──────────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.view');

        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();

        $page    = max(1, (int) $request->input('page', 1));
        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));
        $query   = trim((string) $request->input('q', ''));
        $filters = $request->only(['type', 'status']);

        $result = CustomerModel::search($tenantId, $query, $filters, $page, $perPage);
        $result['data'] = CustomerModel::withSubscriptionCount($result['data']);

        if ($request->expectsJson()) {
            return $response->json($result);
        }

        return $this->renderWithLayout($response, $request, 'admin/customers/index', [
            'title'       => t('nav.customers'),
            'result'      => $result,
            'query'       => $query,
            'filters'     => $filters,
            'types'       => ['household', 'business', 'institution'],
            'statuses'    => ['pending', 'active', 'suspended', 'closed'],
        ]);
    }

    // ── Show ──────────────────────────────────────────────────────────────────

    public function show(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.view');

        $customer = $this->findOrFail($request);
        $locations = \App\Models\ServiceLocationModel::forCustomer(
            (int) $customer['id'],
            (int) $request->get('tenant')->id()
        );
        $portalAccount = null;
        if (!empty($customer['user_id'])) {
            $portalAccount = \App\Core\Database::getInstance()->selectOne(
                "SELECT u.id, u.email, u.status
                 FROM users u JOIN roles r ON r.id=u.role_id
                 WHERE u.id=? AND u.tenant_id=? AND u.deleted_at IS NULL AND r.slug='customer'
                 LIMIT 1",
                [(int) $customer['user_id'], (int) $request->get('tenant')->id()]
            );
        }

        return $this->renderWithLayout($response, $request, 'admin/customers/show', [
            'title'    => e($customer['name']),
            'customer' => $customer,
            'locations' => $locations,
            'portalAccount' => $portalAccount,
        ]);
    }

    public function savePortalAccount(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('customers.edit');
        $customer = $this->findOrFail($request);
        $tenantId = (int) $request->get('tenant')->id();
        $customerId = (int) $customer['id'];
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');
        $confirmation = (string) $request->input('password_confirmation', '');
        $db = \App\Core\Database::getInstance();

        $v = new Validator([
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], $request->get('translator'), $db, $tenantId);
        $v->required('email')->email('email')->maxLength('email', 254)
          ->required('password')->password('password')->confirmed('password');
        if ($v->fails()) {
            Session::flash('error', implode(' ', array_merge(...array_values($v->errors()))));
            return $response->redirect("/customers/{$customerId}");
        }

        $linked = null;
        if (!empty($customer['user_id'])) {
            $linked = $db->selectOne(
                "SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id
                 WHERE u.id=? AND u.tenant_id=? AND u.deleted_at IS NULL AND r.slug='customer' LIMIT 1",
                [(int) $customer['user_id'], $tenantId]
            );
        }

        $emailOwner = $db->selectOne(
            "SELECT id FROM users WHERE tenant_id=? AND email=? AND deleted_at IS NULL LIMIT 1",
            [$tenantId, $email]
        );
        if ($emailOwner && (!$linked || (int) $emailOwner['id'] !== (int) $linked['id'])) {
            Session::flash('error', 'That email is already used by another account.');
            return $response->redirect("/customers/{$customerId}");
        }
        $otherCustomer = $db->selectOne(
            "SELECT id FROM customers WHERE tenant_id=? AND email=? AND id<>? AND deleted_at IS NULL LIMIT 1",
            [$tenantId, $email, $customerId]
        );
        if ($otherCustomer) {
            Session::flash('error', 'That email is already assigned to another customer.');
            return $response->redirect("/customers/{$customerId}");
        }

        $userService = new \App\Services\UserService($db);
        $db->transaction(function () use ($db, $userService, $linked, $customer, $customerId, $tenantId, $email, $password, $request): void {
            if ($linked) {
                $userService->changePassword((int) $linked['id'], $password);
                $db->statement("UPDATE users SET email=?, name=?, updated_at=NOW() WHERE id=? AND tenant_id=?",
                    [$email, $customer['name'], (int) $linked['id'], $tenantId]);
                $userId = (int) $linked['id'];
            } else {
                $role = $db->selectOne("SELECT id FROM roles WHERE slug='customer' AND tenant_id IS NULL LIMIT 1");
                if (!$role) throw new \RuntimeException('Customer portal role is not configured.');
                $created = $userService->create([
                    'tenant_id' => $tenantId,
                    'name' => $customer['name'],
                    'email' => $email,
                    'password' => $password,
                    'role_id' => (int) $role['id'],
                    'status' => 'active',
                    'preferred_locale' => $customer['language'] ?? 'en',
                ]);
                $userId = (int) $created['id'];
            }
            $db->statement("UPDATE customers SET user_id=?, email=?, updated_at=NOW() WHERE id=? AND tenant_id=?",
                [$userId, $email, $customerId, $tenantId]);
        });

        Session::flash('success', 'Customer portal account saved. Share the email and password directly with the customer.');
        return $response->redirect("/customers/{$customerId}");
    }

    public function invoicesShortcut(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('invoices.view');
        $tenantId = $request->get('tenant')->id();
        $customerId = (int) $request->route('id');
        if (!CustomerModel::findBy(['id' => $customerId, 'tenant_id' => $tenantId])) {
            throw new \App\Core\Exceptions\NotFoundException();
        }
        return $response->redirect('/invoices?customer_id=' . $customerId);
    }

    public function ticketsShortcut(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('tickets.view');
        $tenantId = $request->get('tenant')->id();
        $customerId = (int) $request->route('id');
        $customer = CustomerModel::findBy(['id' => $customerId, 'tenant_id' => $tenantId]);
        if (!$customer) throw new \App\Core\Exceptions\NotFoundException();
        return $response->redirect('/tickets?q=' . rawurlencode((string) $customer['name']));
    }

    // ── Create ────────────────────────────────────────────────────────────────

    public function create(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.create');

        return $this->renderWithLayout($response, $request, 'admin/customers/form', [
            'title'    => t('action.create') . ' ' . t('nav.customers'),
            'customer' => null,
            'errors'   => [],
            'old'      => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.create');

        $tenant     = $request->get('tenant');
        $tenantId   = $tenant->id();
        $translator = $request->get('translator');
        $input      = $request->only(['name','type','email','phone','alt_phone','tax_id',
                                       'national_id','language','notes']);

        $v = new Validator($input, $translator, \App\Core\Database::getInstance());
        $v->required('name')->minLength('name', 2)->maxLength('name', 200)
          ->required('type')->in('type', ['household', 'business', 'institution'])
          ->maxLength('email', 254)->maxLength('notes', 2000);

        $hasEmail = trim((string) ($input['email'] ?? '')) !== '';
        $hasPhone = trim((string) ($input['phone'] ?? '')) !== '';

        if (!$hasEmail && !$hasPhone) {
            $v->required('phone'); // triggers error
        }

        if ($hasEmail) {
            $v->email('email')->unique('email', 'customers', 'email', null, $tenantId);
        }

        if ($hasPhone) {
            $phone = $this->normalisePhone($input['phone'], $tenant->country());
            $v->phone('phone', $tenant->country())
              ->unique('phone', 'customers', 'phone', null, $tenantId);
        }

        if ($v->fails()) {
            return $this->renderWithLayout($response, $request, 'admin/customers/form', [
                'title'    => t('action.create') . ' ' . t('nav.customers'),
                'customer' => null,
                'errors'   => $v->errors(),
                'old'      => $input,
            ]);
        }

        $user = $request->get('user');
        $id   = CustomerModel::create([
            'tenant_id'       => $tenantId,
            'uuid'            => \App\Core\BaseModel::generateUuid(),
            'type'            => $input['type'],
            'name'            => trim($input['name']),
            'email'           => $hasEmail ? strtolower(trim($input['email'])) : null,
            'phone'           => $hasPhone ? ($phone ?? trim($input['phone'])) : null,
            'alt_phone'       => $v->string('alt_phone'),
            'tax_id'          => $v->string('tax_id'),
            'language'        => $v->string('language') ?? $tenant->defaultLocale(),
            'notes'           => $v->string('notes'),
            'status'          => 'active',
            'registered_via'  => 'web',
            'source'          => 'manual',
            'created_by'      => $user['id'] ?? null,
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/customers/{$id}");
    }

    // ── Edit ──────────────────────────────────────────────────────────────────

    public function edit(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.edit');

        $customer = $this->findOrFail($request);

        return $this->renderWithLayout($response, $request, 'admin/customers/form', [
            'title'    => t('action.edit') . ': ' . e($customer['name']),
            'customer' => $customer,
            'errors'   => [],
            'old'      => $customer,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.edit');

        $tenant     = $request->get('tenant');
        $tenantId   = $tenant->id();
        $translator = $request->get('translator');
        $customer   = $this->findOrFail($request);
        $id         = (int) $customer['id'];

        $input = $request->only(['name','type','email','phone','alt_phone','tax_id',
                                  'national_id','language','notes','status']);

        $v = new Validator($input, $translator, \App\Core\Database::getInstance());
        $v->required('name')->minLength('name', 2)->maxLength('name', 200)
          ->required('type')->in('type', ['household', 'business', 'institution'])
          ->required('status')->in('status', ['pending','active','suspended','closed']);

        if (!empty($input['email'])) {
            $v->email('email')->unique('email', 'customers', 'email', $id, $tenantId);
        }
        if (!empty($input['phone'])) {
            $v->phone('phone', $tenant->country())
              ->unique('phone', 'customers', 'phone', $id, $tenantId);
        }

        if ($v->fails()) {
            return $this->renderWithLayout($response, $request, 'admin/customers/form', [
                'title'    => t('action.edit') . ': ' . e($customer['name']),
                'customer' => $customer,
                'errors'   => $v->errors(),
                'old'      => $input,
            ]);
        }

        $phone = !empty($input['phone'])
            ? ($this->normalisePhone($input['phone'], $tenant->country()) ?? trim($input['phone']))
            : null;

        CustomerModel::update([
            'name'      => trim($input['name']),
            'type'      => $input['type'],
            'email'     => !empty($input['email']) ? strtolower(trim($input['email'])) : null,
            'phone'     => $phone,
            'alt_phone' => $v->string('alt_phone'),
            'tax_id'    => $v->string('tax_id'),
            'language'  => $v->string('language') ?? $tenant->defaultLocale(),
            'notes'     => $v->string('notes'),
            'status'    => $input['status'],
        ], ['id' => $id, 'tenant_id' => $tenantId]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/customers/{$id}");
    }

    // ── Delete ────────────────────────────────────────────────────────────────

    public function destroy(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.delete');

        $customer = $this->findOrFail($request);
        CustomerModel::delete(['id' => $customer['id'], 'tenant_id' => $request->get('tenant')->id()]);

        Session::flash('success', t('general.deleted'));

        if ($request->expectsJson()) {
            return $response->json(['message' => t('general.deleted')]);
        }
        return $response->redirect('/customers');
    }

    // ── CSV export ────────────────────────────────────────────────────────────

    public function export(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.export');

        $tenantId = $request->get('tenant')->id();

        ob_start();
        $out = fopen('php://output', 'w');
        foreach (CustomerModel::exportCsv($tenantId) as $row) {
            fputcsv($out, is_array($row) ? array_values($row) : $row, ',', '"', '', "\r\n");
        }
        fclose($out);
        $csv = wms_branded_csv((string) ob_get_clean(), 'Customer Export', $request->get('tenant'));

        return $response
            ->header('Content-Type', 'text/csv; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="' . wms_branded_filename('customers_' . date('Ymd') . '.csv', $request->get('tenant')) . '"')
            ->binary($csv, 'text/csv; charset=utf-8');
    }

    // ── CSV import ────────────────────────────────────────────────────────────

    public function importForm(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.create');

        return $this->renderWithLayout($response, $request, 'admin/customers/import', [
            'title' => t('action.import') . ' ' . t('nav.customers'),
        ]);
    }

    public function import(Request $request, Response $response): Response
    {
        $gate = $request->get('gate');
        $gate?->authorize('customers.create');

        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $user     = $request->get('user');

        $file = $request->file('csv_file');
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Session::flash('error', 'No file uploaded.');
            return $response->redirect('/customers/import');
        }

        if (strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) !== 'csv'
            || (int)($file['size'] ?? 0) > 10 * 1024 * 1024) {
            Session::flash('error', 'Choose a CSV file smaller than 10 MB.');
            return $response->redirect('/customers/import');
        }

        $handle = @fopen((string)$file['tmp_name'], 'rb');
        if (!$handle) {
            Session::flash('error', 'The uploaded CSV could not be read.');
            return $response->redirect('/customers/import');
        }

        $firstRow = fgetcsv($handle, null, ',', '"', '');
        while (is_array($firstRow) && str_starts_with(trim((string)($firstRow[0] ?? '')), '# ')) {
            $firstRow = fgetcsv($handle, null, ',', '"', '');
        }
        if (!is_array($firstRow) || $firstRow === []) {
            fclose($handle);
            Session::flash('error', 'The uploaded CSV is empty.');
            return $response->redirect('/customers/import');
        }
        $firstRow[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$firstRow[0]);
        $headerNames = array_map(static fn($value) => strtolower(trim((string)$value)), $firstRow);
        $hasHeader = in_array('name', $headerNames, true)
            && count(array_intersect($headerNames, ['name', 'email', 'phone', 'type'])) >= 2;
        if ($hasHeader) {
            if (count($headerNames) !== count(array_unique($headerNames))) {
                fclose($handle);
                Session::flash('error', 'The CSV header contains duplicate column names.');
                return $response->redirect('/customers/import');
            }
            $headers = $headerNames;
            $firstRow = null;
        } else {
            $headers = null;
        }
        $created = 0;
        $skipped = 0;

        while (($row = $firstRow ?? fgetcsv($handle, null, ',', '"', '')) !== false) {
            $firstRow = null;
            if (count(array_filter($row, static fn($value) => trim((string)$value) !== '')) === 0) {
                continue;
            }
            if ($headers !== null && count($row) !== count($headers)) {
                $skipped++;
                continue;
            }
            $assoc = $headers !== null ? array_combine($headers, $row) : $row;
            if (!is_array($assoc)) {
                $skipped++;
                continue;
            }
            $parsed = CustomerModel::parseCsvRow($assoc, $tenantId);

            if (!empty($parsed['errors'])) {
                $skipped++;
                continue;
            }

            // Skip if phone already exists
            if (!empty($parsed['data']['phone'])) {
                $norm = $this->normalisePhone($parsed['data']['phone'], $tenant->country());
                if ($norm && CustomerModel::findByPhone($norm, $tenantId)) {
                    $skipped++;
                    continue;
                }
                $parsed['data']['phone'] = $norm ?? $parsed['data']['phone'];
            }

            CustomerModel::create(array_merge($parsed['data'], [
                'tenant_id'  => $tenantId,
                'uuid'       => \App\Core\BaseModel::generateUuid(),
                'language'   => $tenant->defaultLocale(),
                'source'     => 'import',
                'created_by' => $user['id'] ?? null,
            ]));
            $created++;
        }
        fclose($handle);

        Session::flash('success', "Imported {$created} customers. Skipped {$skipped} invalid or duplicate rows.");
        return $response->redirect('/customers');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function findOrFail(Request $request): array
    {
        $id       = (int) $request->route('id');
        $tenantId = $request->get('tenant')->id();
        $row      = CustomerModel::findBy(['id' => $id, 'tenant_id' => $tenantId, 'deleted_at' => null]);

        if (!$row) {
            throw new \App\Core\Exceptions\NotFoundException("Customer #{$id} not found.");
        }
        return $row;
    }

    private function normalisePhone(string $phone, string $iso2): ?string
    {
        $configPath = base_path("config/countries/{$iso2}.php");
        if (!file_exists($configPath)) return null;
        $config = require $configPath;
        $helper = new MsisdnHelper([$iso2 => $config]);
        return $helper->normalize($phone, $iso2);
    }

    private function renderWithLayout(Response $res, Request $req, string $view, array $data): Response
    {
        $content = '';
        ob_start();
        extract(array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
        $viewFile = base_path("app/Views/{$view}.php");
        if (file_exists($viewFile)) include $viewFile;
        $content = ob_get_clean();

        return $res->view('layouts/app', array_merge($data, [
            'content' => $content,
            'locale'  => $req->get('locale', 'en'),
            'isRtl'   => $req->get('is_rtl', false),
            'tenant'  => $req->get('tenant'),
            'user'    => $req->get('user'),
            'gate'    => $req->get('gate'),
        ]));
    }
}
