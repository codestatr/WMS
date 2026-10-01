<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\ZoneModel;
use App\Services\Validator;

class ZoneController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.view');
        $tenantId = $request->get('tenant')->id();
        $query    = trim((string) $request->input('q', ''));
        $zones    = ZoneModel::search($tenantId, $query);

        if ($request->expectsJson()) return $response->json($zones);

        return $this->layout($response, $request, 'admin/zones/index', [
            'title' => 'Zones',
            'zones' => $zones,
            'query' => $query,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        return $this->layout($response, $request, 'admin/zones/form', [
            'title' => 'Create Zone', 'zone' => null, 'errors' => [], 'old' => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $tenant = $request->get('tenant');
        $trans  = $request->get('translator');
        $input  = $request->only(['name','area_list','polygon','color','notes']);

        $v = new Validator($input, $trans);
        $v->required('name')->maxLength('name', 150);

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/zones/form', [
                'title' => 'Create Zone', 'zone' => null, 'errors' => $v->errors(), 'old' => $input,
            ]);
        }

        $id = ZoneModel::create([
            'tenant_id'  => $tenant->id(),
            'name'       => $v->string('name'),
            'area_list'  => $v->string('area_list'),
            'polygon'    => $v->string('polygon'),
            'color'      => $v->string('color') ?? \theme_color('sidebar-active-bg'),
            'notes'      => $v->string('notes'),
            'is_active'  => 1,
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/zones/{$id}");
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.view');
        $zone = $this->findOrFail($request);
        $routes = \App\Core\Database::getInstance()->select(
            "SELECT r.*, v.registration AS vehicle_reg, d_u.name AS driver_name
             FROM routes r
             LEFT JOIN vehicles v ON v.id = r.vehicle_id
             LEFT JOIN drivers d ON d.id = r.driver_id
             LEFT JOIN users d_u ON d_u.id = d.user_id
             WHERE r.zone_id = ? AND r.deleted_at IS NULL ORDER BY r.name",
            [$zone['id']]
        );
        return $this->layout($response, $request, 'admin/zones/show', [
            'title' => e($zone['name']),
            'zone'  => $zone,
            'routes'=> $routes,
        ]);
    }

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $zone = $this->findOrFail($request);
        return $this->layout($response, $request, 'admin/zones/form', [
            'title' => 'Edit: ' . e($zone['name']),
            'zone' => $zone, 'errors' => [], 'old' => $zone,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $tenant = $request->get('tenant');
        $zone   = $this->findOrFail($request);
        $trans  = $request->get('translator');
        $input  = $request->only(['name','area_list','polygon','color','notes','is_active']);

        $v = new Validator($input, $trans);
        $v->required('name')->maxLength('name', 150);
        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/zones/form', [
                'title' => 'Edit Zone', 'zone' => $zone, 'errors' => $v->errors(), 'old' => $input,
            ]);
        }

        ZoneModel::update([
            'name'      => $v->string('name'),
            'area_list' => $v->string('area_list'),
            'polygon'   => $v->string('polygon'),
            'color'     => $v->string('color') ?? \theme_color('sidebar-active-bg'),
            'notes'     => $v->string('notes'),
            'is_active' => $v->bool('is_active') ? 1 : 0,
        ], ['id' => $zone['id'], 'tenant_id' => $tenant->id()]);

        Session::flash('success', t('general.saved'));
        return $response->redirect('/zones/' . $zone['id']);
    }

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $zone = $this->findOrFail($request);
        ZoneModel::update(['is_active' => 0], ['id' => $zone['id'], 'tenant_id' => $request->get('tenant')->id()]);
        Session::flash('success', t('general.deleted'));
        return $response->redirect('/zones');
    }

    private function findOrFail(Request $request): array
    {
        $id  = (int) $request->route('id');
        $tid = $request->get('tenant')->id();
        $row = ZoneModel::findBy(['id' => $id, 'tenant_id' => $tid]);
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Zone #{$id} not found.");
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
