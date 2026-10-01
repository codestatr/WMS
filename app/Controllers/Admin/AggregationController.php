<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};
use App\Models\{AggregationCentreModel, BuybackModel};

/**
 * AggregationController — aggregation centres, price lists, stock, buyback transactions.
 *
 * Permissions: aggregation.view, aggregation.manage
 */
class AggregationController
{
    // ── Centres index ─────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('aggregation.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status','search']);
        $page     = max(1,(int)$request->input('page',1));
        $result   = AggregationCentreModel::paginateForTenant($tenantId, $filters, $page);
        $currency = $request->get('tenant')->currencyCode();

        return $this->view($response, $request, 'admin/aggregation/index', [
            'title'    => 'Aggregation Centres',
            'result'   => $result,
            'filters'  => $filters,
            'currency' => $currency,
            'statuses' => ['active','inactive','closed'],
        ]);
    }

    // ── Create / Store ────────────────────────────────────────────────────────

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('aggregation.manage');
        return $this->view($response, $request, 'admin/aggregation/form', [
            'title'  => 'Add Centre', 'centre' => null, 'errors' => [], 'old' => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('aggregation.manage');
        $tenantId = $request->get('tenant')->id();
        $data     = $request->only(['name','location_name','contact_name','contact_phone','notes']);

        if (empty($data['name'])) {
            return $this->view($response, $request, 'admin/aggregation/form', [
                'title' => 'Add Centre', 'centre' => null,
                'errors' => ['name'=>['Name required.']], 'old' => $data,
            ]);
        }

        $id = AggregationCentreModel::createForTenant($tenantId, $data);
        Session::flash('success', 'Aggregation centre added.');
        return $response->redirect("/aggregation/{$id}");
    }

    // ── Show ──────────────────────────────────────────────────────────────────

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('aggregation.view');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $centre   = AggregationCentreModel::findById($id, $tenantId);
        if (!$centre) return $response->status(404)->view('errors/404');

        $db         = Database::getInstance();
        $prices     = AggregationCentreModel::priceLists($id, $tenantId);
        $stock      = AggregationCentreModel::stock($id, $tenantId);
        $stats      = BuybackModel::centreStats($id, $tenantId);
        $categories = $db->select(
            "SELECT id,name FROM waste_categories WHERE (tenant_id=? OR tenant_id IS NULL) AND is_active=1 ORDER BY name",
            [$tenantId]
        );
        $recentTx = BuybackModel::paginateForTenant($tenantId, ['centre_id'=>$id], 1, 10);
        $currency = $request->get('tenant')->currencyCode();

        return $this->view($response, $request, 'admin/aggregation/show', [
            'title'      => $centre['name'],
            'centre'     => $centre,
            'prices'     => $prices,
            'stock'      => $stock,
            'stats'      => $stats,
            'categories' => $categories,
            'recentTx'   => $recentTx['data'],
            'currency'   => $currency,
        ]);
    }

    // ── Edit / Update ─────────────────────────────────────────────────────────

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('aggregation.manage');
        $tenantId = $request->get('tenant')->id();
        $centre   = AggregationCentreModel::findById((int)$request->route('id'), $tenantId);
        if (!$centre) return $response->status(404)->view('errors/404');
        return $this->view($response, $request, 'admin/aggregation/form', [
            'title' => 'Edit Centre', 'centre' => $centre, 'errors' => [], 'old' => $centre,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('aggregation.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $data     = $request->only(['name','location_name','contact_name','contact_phone','status','notes']);
        AggregationCentreModel::updateForTenant($id, $tenantId, $data);
        Session::flash('success', 'Centre updated.');
        return $response->redirect("/aggregation/{$id}");
    }

    // ── Price list ────────────────────────────────────────────────────────────

    public function storePrice(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('aggregation.manage');
        $tenantId = $request->get('tenant')->id();
        $centreId = (int)$request->route('id');
        $data     = $request->only(['waste_category_id','price_minor_per_kg','effective_from','effective_to']);
        $data['currency_code'] = $request->get('tenant')->currencyCode();

        if (empty($data['waste_category_id']) || (int)($data['price_minor_per_kg']??0) <= 0) {
            Session::flash('error', 'Category and price > 0 required.');
        } else {
            AggregationCentreModel::upsertPrice($centreId, $tenantId, $data);
            Session::flash('success', 'Price updated.');
        }
        return $response->redirect("/aggregation/{$centreId}");
    }

    // ── Buyback transactions ──────────────────────────────────────────────────

    public function buybacks(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('aggregation.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['centre_id','from','to']);
        $page     = max(1,(int)$request->input('page',1));
        $result   = BuybackModel::paginateForTenant($tenantId, $filters, $page);
        $db       = Database::getInstance();
        $centres  = $db->select("SELECT id,name FROM aggregation_centres WHERE tenant_id=? AND is_active=1 ORDER BY name",[$tenantId]);
        $currency = $request->get('tenant')->currencyCode();

        return $this->view($response, $request, 'admin/aggregation/buybacks', [
            'title'    => 'Buyback Transactions',
            'result'   => $result,
            'filters'  => $filters,
            'centres'  => $centres,
            'currency' => $currency,
        ]);
    }

    public function storeBuyback(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('aggregation.manage');
        $tenantId = $request->get('tenant')->id();
        $centreId = (int)$request->route('id');
        $data     = $request->only(['waste_category_id','collector_id','seller_name',
                                     'seller_phone','weight_kg','payment_method','notes']);

        $weightKg   = (float)($data['weight_kg']??0);
        $categoryId = (int)($data['waste_category_id']??0);

        if ($weightKg <= 0 || !$categoryId) {
            Session::flash('error', 'Category and weight > 0 required.');
            return $response->redirect("/aggregation/{$centreId}");
        }

        $price = AggregationCentreModel::currentPrice($centreId, $tenantId, $categoryId);
        $pricePerKg = $price ? (int)$price['price_per_kg_minor'] : 0;
        $total      = (int)round($weightKg * $pricePerKg);

        $data['centre_id']           = $centreId;
        $data['price_minor_per_kg']  = $pricePerKg;
        $data['total_minor']         = $total;
        $data['currency_code']       = $request->get('tenant')->currencyCode();
        $sellerName = trim((string)($data['seller_name'] ?? ''));
        $notes = trim((string)($data['notes'] ?? ''));
        $data['notes'] = trim(($sellerName !== '' ? 'Seller: ' . $sellerName : '') . ($notes !== '' ? "\n" . $notes : '')) ?: null;
        $data['recorded_by'] = Session::userId();

        BuybackModel::createForTenant($tenantId, $data);
        Session::flash('success', 'Buyback recorded.');
        return $response->redirect("/aggregation/{$centreId}");
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, ['locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]), EXTR_SKIP);
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) include $file;
        $content = ob_get_clean();
        return $res->view('layouts/app', array_merge($data, ['content'=>$content,'locale'=>$req->get('locale','en'),'isRtl'=>$req->get('is_rtl',false),'tenant'=>$req->get('tenant'),'user'=>$req->get('user'),'gate'=>$req->get('gate')]));
    }
}
