<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Helpers\PlusCode;
use App\Models\{CustomerModel, PropertyModel};
use App\Services\Validator;

/**
 * PropertyController — CRUD, units, occupancy.
 */
class PropertyController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.view');

        $tenantId = $request->get('tenant')->id();
        $page     = max(1, (int) $request->input('page', 1));
        $query    = trim((string) $request->input('q', ''));
        $filters  = $request->only(['billing_mode', 'estate_id']);

        $result = PropertyModel::search($tenantId, $query, $filters, $page);

        if ($request->expectsJson()) {
            return $response->json($result);
        }

        return $this->layout($response, $request, 'admin/properties/index', [
            'title'        => t('nav.properties'),
            'result'       => $result,
            'query'        => $query,
            'filters'      => $filters,
            'billingModes' => ['landlord', 'per_unit', 'fee_split', 'bulk_account'],
        ]);
    }

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.view');
        $property = $this->findOrFail($request);
        $units    = PropertyModel::units((int) $property['id']);
        if (!empty($property['admin_area_id'])) {
            $property['area_label'] = \App\Core\Database::getInstance()->selectOne(
                "SELECT CONCAT(k.name, ' / ', c.name, ' / ', w.name) AS label
                 FROM admin_areas w JOIN admin_areas c ON c.id=w.parent_id
                 JOIN admin_areas k ON k.id=c.parent_id WHERE w.id=? AND w.level=3",
                [(int)$property['admin_area_id']]
            )['label'] ?? null;
        }

        return $this->layout($response, $request, 'admin/properties/show', [
            'title'    => e($property['building_name'] ?? $property['plot_number'] ?? 'Property'),
            'property' => $property,
            'units'    => $units,
            'statement'=> PropertyModel::landlordStatement((int) $property['id'], $request->get('tenant')->id()),
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.create');

        $customerId = (int) $request->input('customer_id', 0);
        $customer   = $customerId
            ? CustomerModel::findBy(['id' => $customerId, 'tenant_id' => $request->get('tenant')->id()])
            : null;

        return $this->layout($response, $request, 'admin/properties/form', [
            'title'    => t('action.create') . ' ' . t('nav.properties'),
            'property' => null,
            'customer' => $customer,
            'errors'   => [],
            'old'      => ['customer_id' => $customerId ?: ''],
            ...$this->areaFormData(),
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.create');

        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $user     = $request->get('user');
        $trans    = $request->get('translator');

        $input = $request->only([
            'customer_id','caretaker_id','estate_id','plot_number','lr_number',
            'building_name','floor_unit','landmark','gate_notes',
            'caretaker_name','caretaker_phone','lat','lng','plus_code',
            'total_units','billing_mode','notes','admin_area_id',
        ]);

        $v = new Validator($input, $trans, \App\Core\Database::getInstance());
        $v->required('billing_mode')
          ->in('billing_mode', ['landlord','per_unit','fee_split','bulk_account'])
          ->min('total_units', 1);

        if (!empty($input['lat'])) $v->numeric('lat');
        if (!empty($input['lng'])) $v->numeric('lng');

        $areaId = $this->validWardId((int)($input['admin_area_id'] ?? 0));
        if (!empty($input['admin_area_id']) && $areaId === null) {
            Session::flash('error', 'Choose a valid ward within the selected county and constituency.');
            return $response->redirect('/properties/create');
        }

        // Auto-generate Plus Code from lat/lng if not provided
        if (empty($input['plus_code']) && !empty($input['lat']) && !empty($input['lng'])) {
            try {
                $input['plus_code'] = PlusCode::encode((float) $input['lat'], (float) $input['lng']);
            } catch (\Throwable) {}
        }

        if (!empty($input['plus_code']) && !PlusCode::isValid($input['plus_code'])) {
            $v->regex('plus_code', '/^$/', 'validation.invalid');  // force error
        }

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/properties/form', [
                'title'    => t('action.create') . ' ' . t('nav.properties'),
                'property' => null,
                'customer' => null,
                'errors'   => $v->errors(),
                'old'      => $input,
                ...$this->areaFormData((int)($input['admin_area_id'] ?? 0)),
            ]);
        }

        $id = PropertyModel::create([
            'tenant_id'       => $tenantId,
            'customer_id'     => $v->int('customer_id'),
            'caretaker_id'    => $v->int('caretaker_id'),
            'estate_id'       => $v->int('estate_id'),
            'admin_area_id'   => $areaId,
            'plot_number'     => $v->string('plot_number'),
            'lr_number'       => $v->string('lr_number'),
            'building_name'   => $v->string('building_name'),
            'floor_unit'      => $v->string('floor_unit'),
            'landmark'        => $v->string('landmark'),
            'gate_notes'      => $v->string('gate_notes'),
            'caretaker_name'  => $v->string('caretaker_name'),
            'caretaker_phone' => $v->string('caretaker_phone'),
            'lat'             => $v->float('lat'),
            'lng'             => $v->float('lng'),
            'plus_code'       => $v->string('plus_code') ? strtoupper($v->string('plus_code')) : null,
            'total_units'     => max(1, $v->int('total_units') ?? 1),
            'billing_mode'    => $input['billing_mode'],
            'notes'           => $v->string('notes'),
            'source'          => 'manual',
        ]);

        // Auto-create unit rows if billing_mode requires per-unit tracking
        $totalUnits = max(1, $v->int('total_units') ?? 1);
        if (in_array($input['billing_mode'], ['per_unit', 'fee_split']) && $totalUnits > 1) {
            for ($u = 1; $u <= $totalUnits; $u++) {
                PropertyModel::createUnit([
                    'tenant_id'   => $tenantId,
                    'property_id' => $id,
                    'unit_number' => (string) $u,
                    'status'      => 'vacant',
                ]);
            }
        }

        Session::flash('success', t('general.saved'));
        return $response->redirect("/properties/{$id}");
    }

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.edit');
        $property = $this->findOrFail($request);

        return $this->layout($response, $request, 'admin/properties/form', [
            'title'    => t('action.edit') . ': ' . e($property['building_name'] ?? $property['plot_number'] ?? 'Property'),
            'property' => $property,
            'customer' => null,
            'errors'   => [],
            'old'      => $property,
            ...$this->areaFormData((int)($property['admin_area_id'] ?? 0)),
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.edit');

        $tenant   = $request->get('tenant');
        $tenantId = $tenant->id();
        $property = $this->findOrFail($request);
        $id       = (int) $property['id'];
        $trans    = $request->get('translator');

        $input = $request->only([
            'customer_id','caretaker_id','estate_id','plot_number','lr_number',
            'building_name','floor_unit','landmark','gate_notes',
            'caretaker_name','caretaker_phone','lat','lng','plus_code',
            'total_units','billing_mode','notes','admin_area_id',
        ]);

        $v = new Validator($input, $trans, \App\Core\Database::getInstance());
        $v->required('billing_mode')
          ->in('billing_mode', ['landlord','per_unit','fee_split','bulk_account']);

        if (!empty($input['lat'])) $v->numeric('lat');
        if (!empty($input['lng'])) $v->numeric('lng');

        $areaId = $this->validWardId((int)($input['admin_area_id'] ?? 0));
        if (!empty($input['admin_area_id']) && $areaId === null) {
            Session::flash('error', 'Choose a valid ward within the selected county and constituency.');
            return $response->redirect("/properties/{$id}/edit");
        }

        if (empty($input['plus_code']) && !empty($input['lat']) && !empty($input['lng'])) {
            try {
                $input['plus_code'] = PlusCode::encode((float) $input['lat'], (float) $input['lng']);
            } catch (\Throwable) {}
        }

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/properties/form', [
                'title'    => t('action.edit') . ': Property',
                'property' => $property,
                'customer' => null,
                'errors'   => $v->errors(),
                'old'      => $input,
                ...$this->areaFormData((int)($input['admin_area_id'] ?? 0)),
            ]);
        }

        PropertyModel::update([
            'customer_id'     => $v->int('customer_id'),
            'estate_id'       => $v->int('estate_id'),
            'admin_area_id'   => $areaId,
            'plot_number'     => $v->string('plot_number'),
            'lr_number'       => $v->string('lr_number'),
            'building_name'   => $v->string('building_name'),
            'landmark'        => $v->string('landmark'),
            'gate_notes'      => $v->string('gate_notes'),
            'caretaker_name'  => $v->string('caretaker_name'),
            'caretaker_phone' => $v->string('caretaker_phone'),
            'lat'             => $v->float('lat'),
            'lng'             => $v->float('lng'),
            'plus_code'       => $v->string('plus_code') ? strtoupper($v->string('plus_code')) : null,
            'billing_mode'    => $input['billing_mode'],
            'notes'           => $v->string('notes'),
        ], ['id' => $id, 'tenant_id' => $tenantId]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/properties/{$id}");
    }

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.delete');
        $property = $this->findOrFail($request);
        PropertyModel::delete(['id' => $property['id'], 'tenant_id' => $request->get('tenant')->id()]);

        Session::flash('success', t('general.deleted'));
        return $response->redirect('/properties');
    }

    // ── Units sub-resource ────────────────────────────────────────────────────

    public function storeUnit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.edit');
        $property = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();
        $trans    = $request->get('translator');

        $input = $request->only(['unit_number', 'floor', 'type', 'notes']);
        $v     = new Validator($input, $trans);
        $v->required('unit_number')->maxLength('unit_number', 30);

        if ($v->fails()) {
            Session::flash('error', implode(' ', $v->allErrors()));
            return $response->redirect("/properties/{$property['id']}");
        }

        PropertyModel::createUnit([
            'tenant_id'   => $tenantId,
            'property_id' => $property['id'],
            'unit_number' => $v->string('unit_number'),
            'floor'       => $v->string('floor'),
            'type'        => $v->string('type'),
            'status'      => 'vacant',
            'notes'       => $v->string('notes'),
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect("/properties/{$property['id']}");
    }

    public function assignOccupant(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.edit');
        $property = $this->findOrFail($request);
        $tenantId = $request->get('tenant')->id();

        $unitId     = (int) $request->input('unit_id', 0);
        $customerId = (int) $request->input('customer_id', 0);
        $moveIn     = $request->input('move_in', date('Y-m-d'));

        if (!$unitId || !$customerId) {
            Session::flash('error', 'Unit and customer are required.');
            return $response->redirect("/properties/{$property['id']}");
        }

        PropertyModel::assignOccupant($tenantId, $unitId, $customerId, $moveIn);
        Session::flash('success', t('general.saved'));
        return $response->redirect("/properties/{$property['id']}");
    }

    public function vacateOccupant(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('properties.edit');
        $property = $this->findOrFail($request);
        $unitId   = (int) $request->input('unit_id', 0);
        $moveOut  = $request->input('move_out', date('Y-m-d'));

        if ($unitId) {
            PropertyModel::vacateOccupant($unitId, $moveOut);
        }

        Session::flash('success', t('general.saved'));
        return $response->redirect("/properties/{$property['id']}");
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** Load Kenya's seeded county → constituency → ward hierarchy for property forms. */
    private function areaFormData(int $wardId = 0): array
    {
        $db = \App\Core\Database::getInstance();
        $areas = $db->select(
            "SELECT id,parent_id,level,name FROM admin_areas WHERE country='KE' AND tenant_id IS NULL AND level BETWEEN 1 AND 3 ORDER BY level,name",
            []
        );
        $byId = [];
        foreach ($areas as $area) $byId[(int)$area['id']] = $area;
        $path = ['county' => 0, 'constituency' => 0, 'ward' => 0];
        if ($wardId && isset($byId[$wardId]) && (int)$byId[$wardId]['level'] === 3) {
            $constituencyId = (int)$byId[$wardId]['parent_id'];
            $countyId = (int)($byId[$constituencyId]['parent_id'] ?? 0);
            $path = ['county' => $countyId, 'constituency' => $constituencyId, 'ward' => $wardId];
        }
        return ['areaTree' => $areas, 'selectedAreaPath' => $path];
    }

    /** Return the selected id only when it is a Kenya ward under constituency/county. */
    private function validWardId(int $wardId): ?int
    {
        if ($wardId <= 0) return null;
        $valid = \App\Core\Database::getInstance()->scalar(
            "SELECT COUNT(*) FROM admin_areas w
             JOIN admin_areas c ON c.id=w.parent_id AND c.level=2 AND c.country='KE'
             JOIN admin_areas k ON k.id=c.parent_id AND k.level=1 AND k.country='KE'
             WHERE w.id=? AND w.level=3 AND w.country='KE' AND w.tenant_id IS NULL",
            [$wardId]
        );
        return $valid ? $wardId : null;
    }


    private function findOrFail(Request $request): array
    {
        $id       = (int) $request->route('id');
        $tenantId = $request->get('tenant')->id();
        $row      = PropertyModel::findBy(['id' => $id, 'tenant_id' => $tenantId]);

        if (!$row) {
            throw new \App\Core\Exceptions\NotFoundException("Property #{$id} not found.");
        }
        return $row;
    }

    private function layout(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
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
