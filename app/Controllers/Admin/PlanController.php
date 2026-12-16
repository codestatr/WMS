<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Money, Request, Response, Session};
use App\Models\ServicePlanModel;
use App\Services\Validator;

/**
 * PlanController — service plan CRUD and add-ons.
 */
class PlanController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('plans.manage');
        $tenantId = $request->get('tenant')->id();

        $plans = ServicePlanModel::active($tenantId);

        if ($request->expectsJson()) return $response->json($plans);

        return $this->layout($response, $request, 'admin/plans/index', [
            'title' => t('nav.plans') ?: 'Service Plans',
            'plans' => $plans,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('plans.manage');
        return $this->layout($response, $request, 'admin/plans/form', [
            'title'  => t('action.create') . ' Plan',
            'plan'   => null,
            'errors' => [],
            'old'    => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('plans.manage');
        $tenant = $request->get('tenant');
        $trans  = $request->get('translator');
        $input  = $request->only(['name','frequency','billing_cycle','payment_model',
                                   'price_amount','bin_size','waste_category_id','sort_order']);

        $v = new Validator($input, $trans);
        $v->required('name')->maxLength('name', 150)
          ->required('frequency')
          ->in('frequency', ['daily','weekly','biweekly','monthly','custom'])
          ->required('billing_cycle')
          ->in('billing_cycle', ['daily','weekly','monthly'])
          ->required('payment_model')
          ->in('payment_model', ['subscription','pay_per_pickup','pay_per_bag','prepaid_wallet'])
          ->required('price_amount')->numeric('price_amount')->min('price_amount', 0);

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/plans/form', [
                'title' => t('action.create') . ' Plan', 'plan' => null,
                'errors' => $v->errors(), 'old' => $input,
            ]);
        }

        $id = ServicePlanModel::create([
            'tenant_id'       => $tenant->id(),
            'name'            => $v->string('name'),
            'frequency'       => $input['frequency'],
            'billing_cycle'   => $input['billing_cycle'],
            'payment_model'   => $input['payment_model'],
            'price_minor'     => Money::of($v->string('price_amount'), $tenant->currencyCode())->minor(),
            'currency_code'   => $tenant->currencyCode(),
            'bin_size'        => $v->string('bin_size'),
            'waste_category_id' => $v->int('waste_category_id'),
            'sort_order'      => $v->int('sort_order') ?? 0,
            'is_active'       => 1,
        ]);

        Session::flash('success', t('general.saved'));
        return $response->redirect('/plans');
    }

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('plans.manage');
        $plan = $this->findOrFail($request);
        return $this->layout($response, $request, 'admin/plans/form', [
            'title' => t('action.edit') . ': ' . e($plan['name']),
            'plan' => $plan, 'errors' => [], 'old' => $plan,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('plans.manage');
        $tenant = $request->get('tenant');
        $trans  = $request->get('translator');
        $plan   = $this->findOrFail($request);
        $input  = $request->only(['name','frequency','billing_cycle','payment_model',
                                   'price_amount','bin_size','waste_category_id','sort_order','is_active']);

        $v = new Validator($input, $trans);
        $v->required('name')->required('frequency')->required('billing_cycle')
          ->required('payment_model')->required('price_amount')->numeric('price_amount')->min('price_amount', 0);

        if ($v->fails()) {
            return $this->layout($response, $request, 'admin/plans/form', [
                'title' => t('action.edit') . ': ' . e($plan['name']),
                'plan' => $plan, 'errors' => $v->errors(), 'old' => $input,
            ]);
        }

        ServicePlanModel::update([
            'name'          => $v->string('name'),
            'frequency'     => $input['frequency'],
            'billing_cycle' => $input['billing_cycle'],
            'payment_model' => $input['payment_model'],
            'price_minor'   => Money::of($v->string('price_amount'), $tenant->currencyCode())->minor(),
            'bin_size'      => $v->string('bin_size'),
            'sort_order'    => $v->int('sort_order') ?? 0,
            'is_active'     => $v->bool('is_active') ? 1 : 0,
        ], ['id' => $plan['id'], 'tenant_id' => $tenant->id()]);

        Session::flash('success', t('general.saved'));
        return $response->redirect('/plans');
    }

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('plans.manage');
        $plan = $this->findOrFail($request);
        ServicePlanModel::delete(['id' => $plan['id'], 'tenant_id' => $request->get('tenant')->id()]);
        Session::flash('success', t('general.deleted'));
        return $response->redirect('/plans');
    }

    private function findOrFail(Request $request): array
    {
        $id  = (int) $request->route('id');
        $tid = $request->get('tenant')->id();
        $row = ServicePlanModel::findBy(['id' => $id, 'tenant_id' => $tid]);
        if (!$row) throw new \App\Core\Exceptions\NotFoundException("Plan #{$id} not found.");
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
