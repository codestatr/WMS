<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\DriverModel;
use App\Services\{UserService, Validator};

class DriverController
{
    private UserService $users;

    public function __construct(UserService $users)
    {
        $this->users = $users;
    }

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('drivers.view');
        $tenantId = $request->get('tenant')->id();
        $drivers  = DriverModel::allForTenant($tenantId, trim((string) $request->input('q', '')));
        return $this->layout($response, $request, 'admin/drivers/index', [
            'title'    => t('nav.vehicles') . ' / Drivers',
            'drivers'  => $drivers,
            'expiring' => DriverModel::expiringLicences($tenantId, 30),
            'query'    => $request->input('q', ''),
        ]);
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('drivers.view');
        $driver = $this->findOrFail($request);
        return $this->layout($response, $request, 'admin/drivers/show', [
            'title'   => e($driver['name']),
            'driver'  => $driver,
            'safety'  => DriverModel::safetyRecords((int) $driver['id']),
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('drivers.manage');
        return $this->layout($response, $request, 'admin/drivers/form', [
            'title' => 'Add Driver', 'driver' => null, 'errors' => [], 'old' => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('drivers.manage');
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $trans    = $request->get('translator');
        $input    = $request->only(['name','email','phone','password',
                                     'licence_number','licence_expiry','licence_class',
                                     'emergency_contact_name','emergency_contact_phone','notes']);

        $v = new Validator($input, $trans, \App\Core\Database::getInstance(), $tenantId);
        $v->required('name')->required('phone')->phone('phone', $tenant->country())
          ->required('password')->password('password')
          ->unique('phone', 'users', 'phone', null, $tenantId)
          ->unique('email', 'users', 'email', null, $tenantId);

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/drivers/form', [
                'title' => 'Add Driver', 'driver' => null, 'errors' => $v->errors(), 'old' => $input,
            ]);
        }

        // Resolve driver role
        $role = \App\Core\Database::getInstance()->selectOne(
            "SELECT id FROM roles WHERE slug = 'driver' AND tenant_id IS NULL LIMIT 1", []
        );

        $user = $this->users->create([
            'tenant_id' => $tenantId,
            'name'      => trim($input['name']),
            'email'     => $v->string('email'),
            'phone'     => $v->string('phone'),
            'password'  => $input['password'],
            'role_id'   => (int) ($role['id'] ?? 0),
            'status'    => 'active',
        ]);

        $driverId = \App\Core\Database::getInstance()->insert(
            "INSERT INTO drivers
                (tenant_id, user_id, licence_number, licence_expiry, licence_class,
                 phone, status, emergency_contact_name, emergency_contact_phone, notes, created_at, updated_at)
             VALUES (?,?,?,?,?,?,  'active',?,?,?,NOW(),NOW())",
            [
                $tenantId, $user['id'],
                $v->string('licence_number'), $v->string('licence_expiry') ?: null,
                $v->string('licence_class'),
                $v->string('phone'),
                $v->string('emergency_contact_name'),
                $v->string('emergency_contact_phone'),
                $v->string('notes'),
            ]
        );

        Session::flash('success', t('general.saved'));
        return $response->redirect("/drivers/{$driverId}");
    }

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('drivers.manage');
        $driver = $this->findOrFail($request);
        return $this->layout($response, $request, 'admin/drivers/form', [
            'title' => 'Edit: ' . e($driver['name']),
            'driver' => $driver, 'errors' => [], 'old' => $driver,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('drivers.manage');
        $tenant = $request->get('tenant');
        $driver = $this->findOrFail($request);
        $trans  = $request->get('translator');
        $input  = $request->only(['licence_number','licence_expiry','licence_class',
                                   'phone','status','emergency_contact_name',
                                   'emergency_contact_phone','notes']);

        \App\Core\Database::getInstance()->statement(
            "UPDATE drivers SET licence_number=?, licence_expiry=?, licence_class=?,
             phone=?, status=?, emergency_contact_name=?, emergency_contact_phone=?,
             notes=?, updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [
                $input['licence_number'] ?? null,
                !empty($input['licence_expiry']) ? $input['licence_expiry'] : null,
                $input['licence_class'] ?? null,
                $input['phone'] ?? null,
                $input['status'] ?? 'active',
                $input['emergency_contact_name'] ?? null,
                $input['emergency_contact_phone'] ?? null,
                $input['notes'] ?? null,
                $driver['id'], $tenant->id(),
            ]
        );

        Session::flash('success', t('general.saved'));
        return $response->redirect('/drivers/' . $driver['id']);
    }

    public function storeSafetyRecord(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('drivers.manage');
        $driver   = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();
        $user     = $request->get('user');
        $trans    = $request->get('translator');
        $input    = $request->only(['type','description','issued_at','expires_at','notes']);

        $v = new Validator($input, $trans);
        $v->required('type')->in('type', ['ppe_issue','training','medical'])
          ->required('description')->required('issued_at')->date('issued_at');

        if ($v->fails()) {
            Session::flash('error', implode(' ', $v->allErrors()));
            return $response->redirect("/drivers/{$driver['id']}");
        }

        // Handle document upload
        $docPath = null;
        if ($request->hasFile('document')) {
            $file = $request->file('document');
            $allowed = ['application/pdf','image/jpeg','image/png','image/webp'];
            if (in_array(mime_content_type($file['tmp_name']), $allowed)) {
                $dir  = storage_path("uploads/attachments/{$tenantId}");
                if (!is_dir($dir)) mkdir($dir, 0750, true);
                $name = 'safety_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
                move_uploaded_file($file['tmp_name'], "{$dir}/{$name}");
                $docPath = "uploads/attachments/{$tenantId}/{$name}";
            }
        }

        DriverModel::addSafetyRecord([
            'tenant_id'     => $tenantId,
            'driver_id'     => $driver['id'],
            'type'          => $input['type'],
            'description'   => $input['description'],
            'issued_at'     => $input['issued_at'],
            'expires_at'    => !empty($input['expires_at']) ? $input['expires_at'] : null,
            'issued_by'     => $user['id'] ?? null,
            'document_path' => $docPath,
            'notes'         => $input['notes'] ?? null,
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/drivers/{$driver['id']}");
    }

    private function findOrFail(Request $request): array
    {
        $id  = (int) $request->route('id');
        $tid = $request->get('tenant')->id();
        $row = \App\Core\Database::getInstance()->selectOne(
            "SELECT d.*, u.name, u.email, u.phone AS user_phone
             FROM drivers d JOIN users u ON u.id = d.user_id
             WHERE d.id = ? AND d.tenant_id = ? AND d.deleted_at IS NULL LIMIT 1",
            [$id, $tid]
        );
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Driver #{$id} not found.");
        return $row;
    }

    private function layout(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, ['locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),
            'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, ['content'=>$content,
            'locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),
            'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]));
    }
}
