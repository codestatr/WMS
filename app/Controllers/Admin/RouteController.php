<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\{RouteModel, VehicleModel, DriverModel, ZoneModel};
use App\Services\Validator;

/**
 * RouteController — CRUD, stop management, drag-drop reorder, optimizer trigger.
 */
class RouteController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.view');
        $tenantId = $request->get('tenant')->id();
        $query    = trim((string) $request->input('q', ''));
        $zoneId   = $request->input('zone_id') ? (int) $request->input('zone_id') : null;
        $routes   = RouteModel::forTenant($tenantId, $query, $zoneId);
        $zones    = ZoneModel::active($tenantId);

        if ($request->expectsJson()) return $response->json($routes);

        return $this->layout($response, $request, 'admin/routes/index', [
            'title'  => t('nav.routes'),
            'routes' => $routes,
            'zones'  => $zones,
            'query'  => $query,
            'zoneId' => $zoneId,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $tenantId = $request->get('tenant')->id();
        return $this->layout($response, $request, 'admin/routes/form', [
            'title'    => 'Create Route',
            'route'    => null,
            'zones'    => ZoneModel::active($tenantId),
            'vehicles' => VehicleModel::active($tenantId),
            'drivers'  => DriverModel::active($tenantId),
            'errors'   => [], 'old' => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $trans    = $request->get('translator');
        $input    = $request->only(['zone_id','name','vehicle_id','driver_id',
                                     'estimated_duration_min','estimated_distance_km','notes']);

        $v = new Validator($input, $trans);
        $v->required('name')->maxLength('name', 150)
          ->required('zone_id')->integer('zone_id');

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/routes/form', [
                'title' => 'Create Route', 'route' => null, 'errors' => $v->errors(), 'old' => $input,
                'zones' => ZoneModel::active($tenantId),
                'vehicles' => VehicleModel::active($tenantId),
                'drivers'  => DriverModel::active($tenantId),
            ]);
        }

        $id = RouteModel::create([
            'tenant_id'               => $tenantId,
            'zone_id'                 => $v->int('zone_id'),
            'name'                    => $v->string('name'),
            'vehicle_id'              => $v->int('vehicle_id'),
            'driver_id'               => $v->int('driver_id'),
            'estimated_duration_min'  => $v->int('estimated_duration_min'),
            'estimated_distance_km'   => $v->float('estimated_distance_km'),
            'notes'                   => $v->string('notes'),
            'is_active'               => 1,
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/routes/{$id}");
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.view');
        $route = $this->findOrFail($request);
        $stops = RouteModel::stops((int) $route['id']);
        $locations = RouteModel::serviceLocations((int) $request->get('tenant')->id());

        return $this->layout($response, $request, 'admin/routes/show', [
            'title' => e($route['name']),
            'route' => $route,
            'stops' => $stops,
            'locations' => $locations,
        ]);
    }

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $route    = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();
        return $this->layout($response, $request, 'admin/routes/form', [
            'title'    => 'Edit: ' . e($route['name']),
            'route'    => $route,
            'zones'    => ZoneModel::active($tenantId),
            'vehicles' => VehicleModel::active($tenantId),
            'drivers'  => DriverModel::active($tenantId),
            'errors'   => [], 'old' => $route,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $route    = $this->findOrFail($request);
        $trans    = $request->get('translator');
        $input    = $request->only(['zone_id','name','vehicle_id','driver_id',
                                     'estimated_duration_min','estimated_distance_km','notes','is_active']);

        $v = new Validator($input, $trans);
        $v->required('name')->required('zone_id');
        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/routes/form', [
                'title' => 'Edit Route', 'route' => $route, 'errors' => $v->errors(), 'old' => $input,
                'zones' => ZoneModel::active($tenantId),
                'vehicles' => VehicleModel::active($tenantId),
                'drivers'  => DriverModel::active($tenantId),
            ]);
        }

        RouteModel::update([
            'zone_id'                => $v->int('zone_id'),
            'name'                   => $v->string('name'),
            'vehicle_id'             => $v->int('vehicle_id'),
            'driver_id'              => $v->int('driver_id'),
            'estimated_duration_min' => $v->int('estimated_duration_min'),
            'estimated_distance_km'  => $v->float('estimated_distance_km'),
            'notes'                  => $v->string('notes'),
            'is_active'              => $v->bool('is_active') ? 1 : 0,
        ], ['id' => $route['id'], 'tenant_id' => $tenantId]);

        Session::flash('success', t('general.saved'));
        return $response->redirect('/routes/' . $route['id']);
    }

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $route = $this->findOrFail($request);
        RouteModel::delete(['id' => $route['id'], 'tenant_id' => $request->get('tenant')->id()]);
        Session::flash('success', t('general.deleted'));
        return $response->redirect('/routes');
    }

    // ── Stops ─────────────────────────────────────────────────────────────────

    public function addStop(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $route      = $this->findOrFail($request);
        $locationId = (int) $request->input('service_location_id', 0);
        $tenantId   = $request->get('tenant')->id();

        if (!$locationId) {
            Session::flash('error', 'Service location required.');
            return $response->redirect("/routes/{$route['id']}");
        }

        $validLocation = \App\Core\Database::getInstance()->scalar(
            'SELECT COUNT(*) FROM service_locations WHERE id = ? AND tenant_id = ?',
            [$locationId, $tenantId]
        );
        if (!(int) $validLocation) {
            Session::flash('error', 'Select a valid service location for this tenant.');
            return $response->redirect("/routes/{$route['id']}");
        }

        RouteModel::addStop($tenantId, (int) $route['id'], $locationId);
        Session::flash('success', t('general.saved'));
        return $response->redirect("/routes/{$route['id']}");
    }

    public function removeStop(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $route  = $this->findOrFail($request);
        $stopId = (int) $request->route('stop_id');
        RouteModel::removeStop($stopId, (int) $route['id']);
        Session::flash('success', t('general.saved'));
        return $response->redirect("/routes/{$route['id']}");
    }

    /**
     * Drag-drop reorder endpoint — accepts JSON array of stop IDs.
     * POST /routes/{id}/reorder  body: {"order": [3,1,2]}
     */
    public function reorderStops(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $route = $this->findOrFail($request);
        $order = $request->json()['order'] ?? [];

        if (!is_array($order) || empty($order)) {
            return $response->status(400)->json(['error' => 'order array required']);
        }

        RouteModel::reorderStops((int) $route['id'], array_map('intval', $order));
        return $response->json(['success' => true, 'count' => count($order)]);
    }

    /**
     * Trigger route optimization and return the suggested stop order.
     * POST /routes/{id}/optimize
     */
    public function optimize(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('routes.manage');
        $route  = $this->findOrFail($request);
        $stops  = RouteModel::stops((int) $route['id']);
        $vehicle = null;

        if (!empty($route['vehicle_id'])) {
            $vehicle = VehicleModel::find((int) $route['vehicle_id']);
        }

        $optimizer    = new \App\Services\RouteOptimizer();
        $optimized    = $optimizer->optimize($stops, $vehicle);

        // Apply the optimized order
        RouteModel::reorderStops((int) $route['id'], array_column($optimized, 'id'));

        return $response->json([
            'success'           => true,
            'optimized_order'   => array_column($optimized, 'id'),
            'estimated_distance_km' => $optimizer->totalDistanceKm(),
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function findOrFail(Request $request): array
    {
        $id  = (int) $request->route('id');
        $tid = $request->get('tenant')->id();
        $row = RouteModel::findByIdWithDetails($id, $tid);
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Route #{$id} not found.");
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
