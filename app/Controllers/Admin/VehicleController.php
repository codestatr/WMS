<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\VehicleModel;
use App\Services\Validator;

class VehicleController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('vehicles.view');
        $tenantId = $request->get('tenant')->id();
        $vehicles = VehicleModel::allForTenant($tenantId, trim((string) $request->input('q', '')));
        if ($request->expectsJson()) return $response->json($vehicles);
        return $this->layout($response, $request, 'admin/vehicles/index', [
            'title' => t('nav.vehicles'), 'vehicles' => $vehicles,
            'query' => $request->input('q', ''),
            'expiring' => VehicleModel::expiringSoon($tenantId, 30),
            'maintenanceDue' => VehicleModel::maintenanceDueSoon($tenantId, 30),
        ]);
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('vehicles.view');
        $v = $this->findOrFail($request);
        return $this->layout($response, $request, 'admin/vehicles/show', [
            'title'       => e($v['registration']),
            'vehicle'     => $v,
            'maintenance' => VehicleModel::maintenanceLog((int) $v['id']),
            'fuel'        => VehicleModel::fuelLog((int) $v['id']),
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('vehicles.manage');
        return $this->layout($response, $request, 'admin/vehicles/form', [
            'title' => 'Add Vehicle', 'vehicle' => null, 'errors' => [], 'old' => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('vehicles.manage');
        $tenant = $request->get('tenant');
        $trans  = $request->get('translator');
        $input  = $request->only(['registration','type','make','model','year',
                                   'capacity_kg','capacity_m3','fuel_type',
                                   'insurance_expiry','inspection_expiry','notes']);
        $v = new Validator($input, $trans);
        $v->required('registration')->maxLength('registration', 20);
        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/vehicles/form', [
                'title' => 'Add Vehicle', 'vehicle' => null, 'errors' => $v->errors(), 'old' => $input,
            ]);
        }
        $id = VehicleModel::create([
            'tenant_id'         => $tenant->id(),
            'registration'      => strtoupper(trim($input['registration'])),
            'type'              => $v->string('type') ?? 'truck',
            'make'              => $v->string('make'),
            'model'             => $v->string('model'),
            'year'              => $v->int('year'),
            'capacity_kg'       => $v->float('capacity_kg'),
            'capacity_m3'       => $v->float('capacity_m3'),
            'fuel_type'         => $v->string('fuel_type'),
            'insurance_expiry'  => $v->string('insurance_expiry') ?: null,
            'inspection_expiry' => $v->string('inspection_expiry') ?: null,
            'notes'             => $v->string('notes'),
            'status'            => 'active',
        ]);
        Session::flash('success', t('general.saved'));
        return $response->redirect("/vehicles/{$id}");
    }

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('vehicles.manage');
        $vehicle = $this->findOrFail($request);
        return $this->layout($response, $request, 'admin/vehicles/form', [
            'title' => 'Edit: ' . e($vehicle['registration']),
            'vehicle' => $vehicle, 'errors' => [], 'old' => $vehicle,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('vehicles.manage');
        $tenant  = $request->get('tenant');
        $vehicle = $this->findOrFail($request);
        $trans   = $request->get('translator');
        $input   = $request->only(['registration','type','make','model','year',
                                    'capacity_kg','capacity_m3','fuel_type',
                                    'insurance_expiry','inspection_expiry','status','notes']);
        $v = new Validator($input, $trans);
        $v->required('registration');
        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/vehicles/form', [
                'title' => 'Edit Vehicle', 'vehicle' => $vehicle, 'errors' => $v->errors(), 'old' => $input,
            ]);
        }
        VehicleModel::update([
            'registration'      => strtoupper(trim($input['registration'])),
            'type'              => $v->string('type') ?? 'truck',
            'make'              => $v->string('make'),
            'model'             => $v->string('model'),
            'year'              => $v->int('year'),
            'capacity_kg'       => $v->float('capacity_kg'),
            'capacity_m3'       => $v->float('capacity_m3'),
            'fuel_type'         => $v->string('fuel_type'),
            'insurance_expiry'  => $v->string('insurance_expiry') ?: null,
            'inspection_expiry' => $v->string('inspection_expiry') ?: null,
            'status'            => $input['status'] ?? 'active',
            'notes'             => $v->string('notes'),
        ], ['id' => $vehicle['id'], 'tenant_id' => $tenant->id()]);
        Session::flash('success', t('general.saved'));
        return $response->redirect('/vehicles/' . $vehicle['id']);
    }

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('vehicles.manage');
        $v = $this->findOrFail($request);
        VehicleModel::delete(['id' => $v['id'], 'tenant_id' => $request->get('tenant')->id()]);
        Session::flash('success', t('general.deleted'));
        return $response->redirect('/vehicles');
    }

    public function storeMaintenance(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('vehicles.manage');
        $vehicle  = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();
        $trans    = $request->get('translator');
        $input    = $request->only(['type','description','performed_at','next_due_at',
                                     'odometer_km','cost_minor','vendor','notes']);
        $v = new Validator($input, $trans);
        $v->required('type')->required('performed_at')->date('performed_at');
        if ($v->fails()) {
            Session::flash('error', implode(' ', $v->allErrors()));
            return $response->redirect("/vehicles/{$vehicle['id']}");
        }
        VehicleModel::addMaintenance(array_merge($input, [
            'tenant_id' => $tenantId, 'vehicle_id' => $vehicle['id'],
            'currency_code' => $request->get('tenant')->currencyCode(),
        ]));
        Session::flash('success', t('general.saved'));
        return $response->redirect("/vehicles/{$vehicle['id']}");
    }

    public function storeFuel(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('vehicles.manage');
        $vehicle  = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();
        $trans    = $request->get('translator');
        $input    = $request->only(['litres','cost_minor','odometer_km','fuelled_at','station','driver_id','notes']);
        $v = new Validator($input, $trans);
        $v->required('litres')->numeric('litres')->required('fuelled_at');
        if ($v->fails()) {
            Session::flash('error', implode(' ', $v->allErrors()));
            return $response->redirect("/vehicles/{$vehicle['id']}");
        }
        VehicleModel::addFuelLog(array_merge($input, [
            'tenant_id' => $tenantId, 'vehicle_id' => $vehicle['id'],
            'currency_code' => $request->get('tenant')->currencyCode(),
        ]));
        Session::flash('success', t('general.saved'));
        return $response->redirect("/vehicles/{$vehicle['id']}");
    }

    private function findOrFail(Request $request): array
    {
        $id  = (int) $request->route('id');
        $tid = $request->get('tenant')->id();
        $row = VehicleModel::findBy(['id' => $id, 'tenant_id' => $tid]);
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Vehicle #{$id} not found.");
        return $row;
    }

    private function layout(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        // Capture request context once, then reuse it for both the page and shell.
        // This also avoids a second request lookup during shell rendering.
        $context = [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ];
        extract(array_merge($data, $context));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, $context, ['content' => $content]));
    }
}
