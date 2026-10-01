<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response, Session};
use App\Models\{CustomerModel, ServiceLocationModel, ServicePlanModel, SubscriptionModel};
use App\Services\Validator;

/**
 * SubscriptionController — subscribe, upgrade, pause, cancel, proration.
 */
class SubscriptionController
{
    public function all(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.view');
        $tenantId = $request->get('tenant')->id();
        $query = mb_substr(trim((string) $request->input('q', '')), 0, 120);
        $status = (string) $request->input('status', '');
        $allowedStatuses = ['active', 'paused', 'cancelled', 'expired', 'pending'];
        if (!in_array($status, $allowedStatuses, true)) {
            $status = '';
        }
        $page = max(1, (int) $request->input('page', 1));
        $result = SubscriptionModel::searchForTenant($tenantId, $query, $status, $page);

        if ($request->expectsJson()) {
            return $response->json($result);
        }

        return $this->layout($response, $request, 'admin/subscriptions/list', [
            'title' => t('nav.subscriptions'),
            'subscriptions' => $result['data'],
            'pagination' => $result,
            'filters' => ['q' => $query, 'status' => $status],
        ]);
    }

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.view');
        $tenantId   = $request->get('tenant')->id();
        $customerId = (int) $request->route('customer_id');

        $customer      = CustomerModel::findBy(['id' => $customerId, 'tenant_id' => $tenantId]);
        if (!$customer) throw new \App\Core\Exceptions\NotFoundException();

        $subscriptions = SubscriptionModel::forCustomer($customerId, $tenantId);
        $plans         = ServicePlanModel::active($tenantId);
        $locations     = ServiceLocationModel::forCustomer($customerId, $tenantId);

        return $this->layout($response, $request, 'admin/subscriptions/index', [
            'title'         => t('nav.schedules') . ': ' . e($customer['name']),
            'customer'      => $customer,
            'subscriptions' => $subscriptions,
            'plans'         => $plans,
            'locations'     => $locations,
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.manage');
        $tenant     = $request->get('tenant');
        $tenantId   = $tenant->id();
        $customerId = (int) $request->route('customer_id');
        $trans      = $request->get('translator');
        $user       = $request->get('user');

        $input = $request->only(['plan_id','service_location_id','start_date','price_override_minor','grace_days']);

        $v = new Validator($input, $trans);
        $v->required('plan_id')->integer('plan_id')
          ->required('start_date')->date('start_date');

        if ($v->fails()) {
            Session::flash('error', implode(' ', $v->allErrors()));
            return $response->redirect("/customers/{$customerId}/subscriptions");
        }

        $customer = CustomerModel::findBy(['id' => $customerId, 'tenant_id' => $tenantId]);
        $plan = ServicePlanModel::findBy(['id' => (int) $input['plan_id'], 'tenant_id' => $tenantId, 'is_active' => 1]);
        if (!$customer || !$plan) {
            throw new \App\Core\Exceptions\NotFoundException();
        }
        $locationId = !empty($input['service_location_id']) ? (int) $input['service_location_id'] : null;
        if ($locationId !== null && !ServiceLocationModel::findBy([
            'id' => $locationId,
            'customer_id' => $customerId,
            'tenant_id' => $tenantId,
        ])) {
            throw new \App\Core\Exceptions\NotFoundException();
        }

        $priceOverride = !empty($input['price_override_minor']) && (int) $input['price_override_minor'] > 0
            ? (int) $input['price_override_minor']
            : null;

        $id = SubscriptionModel::subscribe(
            $tenantId,
            $customerId,
            (int) $input['plan_id'],
            $locationId,
            $input['start_date'],
            $priceOverride,
            (int) ($input['grace_days'] ?? 7),
            $user['id'] ?? null
        );

        Session::flash('success', t('general.saved'));
        return $response->redirect("/customers/{$customerId}/subscriptions");
    }

    public function cancel(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $reason   = (string) $request->input('reason', '');
        $immediate = $request->bool('immediate');

        $sub = SubscriptionModel::findBy(['id' => $id, 'tenant_id' => $tenantId]);
        if (!$sub) throw new \App\Core\Exceptions\NotFoundException();

        SubscriptionModel::cancel($id, $tenantId, $reason, $immediate);

        Session::flash('success', t('status.cancelled'));
        return $response->redirect("/customers/{$sub['customer_id']}/subscriptions");
    }

    public function pause(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.manage');
        $tenantId   = $request->get('tenant')->id();
        $id         = (int) $request->route('id');
        $pauseUntil = (string) $request->input('pause_until', '');

        $sub = SubscriptionModel::findBy(['id' => $id, 'tenant_id' => $tenantId]);
        if (!$sub) throw new \App\Core\Exceptions\NotFoundException();

        if (!$pauseUntil) {
            Session::flash('error', 'Pause until date is required.');
            return $response->redirect("/customers/{$sub['customer_id']}/subscriptions");
        }

        SubscriptionModel::pause($id, $tenantId, $pauseUntil);
        Session::flash('success', 'Subscription paused.');
        return $response->redirect("/customers/{$sub['customer_id']}/subscriptions");
    }

    public function resume(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        $sub = SubscriptionModel::findBy(['id' => $id, 'tenant_id' => $tenantId]);
        if (!$sub) throw new \App\Core\Exceptions\NotFoundException();

        SubscriptionModel::resume($id, $tenantId);
        Session::flash('success', 'Subscription resumed.');
        return $response->redirect("/customers/{$sub['customer_id']}/subscriptions");
    }

    public function changePlan(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('subscriptions.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $newPlanId = (int) $request->input('plan_id', 0);
        $user     = $request->get('user');

        $sub = SubscriptionModel::findBy(['id' => $id, 'tenant_id' => $tenantId]);
        if (!$sub) throw new \App\Core\Exceptions\NotFoundException();

        $result = SubscriptionModel::changePlan($id, $tenantId, $newPlanId, $user['id'] ?? 0);
        $currency = $request->get('tenant')->currencyCode();

        if ($result['proration_minor'] > 0) {
            Session::flash('info', 'Plan changed. Prorated credit: ' . format_money($result['proration_minor'], $currency));
        } else {
            Session::flash('success', t('general.saved'));
        }

        return $response->redirect("/customers/{$sub['customer_id']}/subscriptions");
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
