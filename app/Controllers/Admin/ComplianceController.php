<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\{ComplianceInstanceModel, ComplianceTemplateModel};
use App\Services\Validator;

/**
 * ComplianceController — compliance register, instances, documents.
 */
class ComplianceController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('compliance.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status','reference_type']);

        // Refresh computed statuses on every page load (cheap — single UPDATE)
        ComplianceInstanceModel::refreshStatuses($tenantId);

        $instances = ComplianceInstanceModel::forTenant($tenantId, $filters);
        $expiring  = ComplianceInstanceModel::expiringSoon($tenantId, 60);

        return $this->layout($response, $request, 'admin/compliance/index', [
            'title'     => 'Compliance Register',
            'instances' => $instances,
            'expiring'  => $expiring,
            'filters'   => $filters,
            'statuses'  => ['current','expiring_soon','expired','pending','exempted'],
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('compliance.manage');
        $tenantId = $request->get('tenant')->id();
        $country  = $request->get('tenant')->country();
        $templates = ComplianceTemplateModel::forTenant($tenantId, $country);

        return $this->layout($response, $request, 'admin/compliance/form', [
            'title'     => 'New Compliance Record',
            'instance'  => null,
            'templates' => $templates,
            'errors'    => [], 'old' => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('compliance.manage');
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $trans    = $request->get('translator');
        $input    = $request->only(['template_id','reference_type','reference_id',
                                     'licence_number','issue_date','expiry_date','notes']);

        $v = new Validator($input, $trans);
        $v->required('template_id')->integer('template_id');
        if (!empty($input['issue_date']))   $v->date('issue_date');
        if (!empty($input['expiry_date']))  $v->date('expiry_date');

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/compliance/form', [
                'title'     => 'New Compliance Record',
                'instance'  => null,
                'templates' => ComplianceTemplateModel::forTenant($tenantId, $tenant->country()),
                'errors'    => $v->errors(), 'old' => $input,
            ]);
        }

        $id = ComplianceInstanceModel::create([
            'tenant_id'      => $tenantId,
            'template_id'    => $v->int('template_id'),
            'reference_type' => $v->string('reference_type'),
            'reference_id'   => $v->int('reference_id'),
            'licence_number' => $v->string('licence_number'),
            'issue_date'     => $v->string('issue_date') ?: null,
            'expiry_date'    => $v->string('expiry_date') ?: null,
            'status'         => 'pending',
            'notes'          => $v->string('notes'),
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/compliance/{$id}");
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('compliance.view');
        $instance  = $this->findOrFail($request);
        $docs      = ComplianceInstanceModel::documents((int) $instance['id']);

        return $this->layout($response, $request, 'admin/compliance/show', [
            'title'    => e($instance['template_name']),
            'instance' => $instance,
            'docs'     => $docs,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('compliance.manage');
        $tenant   = $request->get('tenant');
        $instance = $this->findOrFail($request);
        $input    = $request->only(['licence_number','issue_date','expiry_date','status','notes']);

        ComplianceInstanceModel::update([
            'licence_number' => $input['licence_number'] ?? null,
            'issue_date'     => !empty($input['issue_date'])  ? $input['issue_date']  : null,
            'expiry_date'    => !empty($input['expiry_date']) ? $input['expiry_date'] : null,
            'status'         => $input['status'] ?? 'pending',
            'notes'          => $input['notes'] ?? null,
        ], ['id' => $instance['id'], 'tenant_id' => $tenant->id()]);

        Session::flash('success', t('general.saved'));
        return $response->redirect('/compliance/' . $instance['id']);
    }

    public function uploadDocument(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('compliance.manage');
        $instance = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();
        $user     = $request->get('user');

        if (!$request->hasFile('document')) {
            Session::flash('error', 'No file selected.');
            return $response->redirect("/compliance/{$instance['id']}");
        }

        $file    = $request->file('document');
        $allowed = ['application/pdf','image/jpeg','image/png','image/webp'];
        if (!in_array(mime_content_type($file['tmp_name']), $allowed)) {
            Session::flash('error', 'Only PDF and images are allowed.');
            return $response->redirect("/compliance/{$instance['id']}");
        }

        $dir  = storage_path("uploads/attachments/{$tenantId}");
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $name = 'compliance_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
        move_uploaded_file($file['tmp_name'], "{$dir}/{$name}");

        ComplianceInstanceModel::addDocument([
            'tenant_id'   => $tenantId,
            'instance_id' => $instance['id'],
            'name'        => $file['name'],
            'file_path'   => "uploads/attachments/{$tenantId}/{$name}",
            'uploaded_by' => $user['id'] ?? null,
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/compliance/{$instance['id']}");
    }

    private function findOrFail(Request $request): array
    {
        $id  = (int) $request->route('id');
        $tid = $request->get('tenant')->id();
        $row = \App\Core\Database::getInstance()->selectOne(
            "SELECT ci.*, ct.name AS template_name, ct.category, ct.verify_note
             FROM compliance_instances ci
             JOIN compliance_templates ct ON ct.id = ci.template_id
             WHERE ci.id = ? AND ci.tenant_id = ? LIMIT 1",
            [$id, $tid]
        );
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Compliance instance #{$id} not found.");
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
