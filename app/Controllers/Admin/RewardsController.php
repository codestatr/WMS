<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};
use App\Services\RewardsService;

/**
 * RewardsController — admin management of the rewards programme.
 *
 * Tabs/sections:
 *   /rewards/rules       — rule CRUD
 *   /rewards/catalogue   — catalogue item CRUD
 *   /rewards/ledger      — full points ledger (all customers)
 *   /rewards/redemptions — redemption list with fulfil/cancel actions
 *
 * Permissions:
 *   rewards.view    → read-only views
 *   rewards.manage  → create/edit rules + catalogue
 *   rewards.fulfil  → fulfil/cancel redemptions
 */
class RewardsController
{
    private function service(): RewardsService
    {
        return new RewardsService(Database::getInstance());
    }

    // ── Rules ─────────────────────────────────────────────────────────────────

    public function rules(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.view');
        $tenantId = $request->get('tenant')->id();
        $rules    = $this->service()->allRules($tenantId);

        return $this->view($response, $request, 'admin/rewards/rules', [
            'title'         => 'Reward Rules',
            'rules'         => $rules,
            'triggerEvents' => $this->triggerEvents(),
            'errors'        => [],
            'old'           => [],
        ]);
    }

    public function storeRule(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.manage');
        $tenantId = $request->get('tenant')->id();
        $data     = $request->only(['name','trigger_event','points_awarded','max_per_period','period_days','is_active','sort_order']);

        if (empty($data['name']) || empty($data['trigger_event']) || (int)($data['points_awarded'] ?? 0) <= 0) {
            Session::flash('error', 'Name, trigger event, and points > 0 are required.');
            return $response->redirect('/rewards/rules');
        }

        $this->service()->createRule($tenantId, $data);
        Session::flash('success', 'Rule created.');
        return $response->redirect('/rewards/rules');
    }

    public function updateRule(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $data     = $request->only(['name','trigger_event','points_awarded','max_per_period','period_days','is_active','sort_order']);

        $this->service()->updateRule($id, $tenantId, $data);
        Session::flash('success', 'Rule updated.');
        return $response->redirect('/rewards/rules');
    }

    public function deleteRule(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.manage');
        $this->service()->deleteRule((int)$request->route('id'), $request->get('tenant')->id());
        Session::flash('success', 'Rule deleted.');
        return $response->redirect('/rewards/rules');
    }

    // ── Catalogue ─────────────────────────────────────────────────────────────

    public function catalogue(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.view');
        $tenantId = $request->get('tenant')->id();
        $items    = $this->service()->catalogue($tenantId);

        return $this->view($response, $request, 'admin/rewards/catalogue', [
            'title'  => 'Reward Catalogue',
            'items'  => $items,
            'errors' => [],
            'old'    => [],
        ]);
    }

    public function storeCatalogueItem(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.manage');
        $tenantId = $request->get('tenant')->id();
        $data     = $request->only(['name','description','points_cost','stock','is_active','sort_order']);

        if (empty($data['name']) || (int)($data['points_cost'] ?? 0) <= 0) {
            Session::flash('error', 'Name and points cost > 0 are required.');
            return $response->redirect('/rewards/catalogue');
        }

        $this->service()->createCatalogueItem($tenantId, $data);
        Session::flash('success', 'Catalogue item added.');
        return $response->redirect('/rewards/catalogue');
    }

    public function updateCatalogueItem(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $data     = $request->only(['name','description','points_cost','stock','is_active','sort_order']);

        $this->service()->updateCatalogueItem($id, $tenantId, $data);
        Session::flash('success', 'Catalogue item updated.');
        return $response->redirect('/rewards/catalogue');
    }

    public function deleteCatalogueItem(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        Database::getInstance()->statement(
            "UPDATE reward_catalogue SET is_active=0, updated_at=NOW() WHERE id=? AND tenant_id=?",
            [$id, $tenantId]
        );
        Session::flash('success', 'Item deactivated.');
        return $response->redirect('/rewards/catalogue');
    }

    // ── Ledger ────────────────────────────────────────────────────────────────

    public function ledger(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.view');
        $tenantId   = $request->get('tenant')->id();
        $db         = Database::getInstance();
        $customerId = (int) $request->input('customer_id', 0);
        $page       = max(1, (int) $request->input('page', 1));
        $perPage    = 40;

        $where    = 'rp.tenant_id = ?';
        $bindings = [$tenantId];
        if ($customerId) {
            $where    .= ' AND rp.customer_id = ?';
            $bindings[] = $customerId;
        }

        $total  = (int) $db->scalar("SELECT COUNT(*) FROM reward_points rp WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $rows = $db->select(
            "SELECT rp.*, c.name AS customer_name, rr.name AS rule_name
             FROM reward_points rp
             LEFT JOIN customers c ON c.id = rp.customer_id
             LEFT JOIN reward_rules rr ON rr.id = rp.rule_id
             WHERE {$where}
             ORDER BY rp.created_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        // Top 10 balances
        $topCustomers = $db->select(
            "SELECT rp.customer_id, c.name AS customer_name,
                    SUM(CASE WHEN rp.type='credit' THEN rp.points ELSE 0 END) -
                    SUM(CASE WHEN rp.type='debit'  THEN rp.points ELSE 0 END) AS balance
             FROM reward_points rp
             LEFT JOIN customers c ON c.id = rp.customer_id
             WHERE rp.tenant_id=?
             GROUP BY rp.customer_id, c.name
             ORDER BY balance DESC LIMIT 10",
            [$tenantId]
        );

        // Adjust form data
        $svc = $this->service();

        return $this->view($response, $request, 'admin/rewards/ledger', [
            'title'        => 'Rewards Ledger',
            'rows'         => $rows,
            'total'        => $total,
            'page'         => $page,
            'per_page'     => $perPage,
            'last_page'    => (int) ceil($total / $perPage) ?: 1,
            'customerId'   => $customerId,
            'topCustomers' => $topCustomers,
        ]);
    }

    public function adjust(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.manage');
        $tenantId   = $request->get('tenant')->id();
        $customerId = (int) $request->input('customer_id', 0);
        $points     = (int) $request->input('points', 0);
        $desc       = mb_substr(trim((string) $request->input('description', '')), 0, 255);

        if (!$customerId || $points === 0 || !$desc) {
            Session::flash('error', 'Customer, non-zero points, and description are required.');
            return $response->redirect('/rewards/ledger');
        }

        $this->service()->adjust($customerId, $tenantId, $points, $desc, Session::userId());
        Session::flash('success', 'Points adjusted: ' . ($points > 0 ? '+' : '') . $points);
        return $response->redirect('/rewards/ledger?customer_id=' . $customerId);
    }

    // ── Redemptions ───────────────────────────────────────────────────────────

    public function redemptions(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.view');
        $tenantId = $request->get('tenant')->id();
        $filters  = $request->only(['status', 'customer_id']);
        $page     = max(1, (int) $request->input('page', 1));
        $result   = $this->service()->redemptions($tenantId, $filters, $page);

        return $this->view($response, $request, 'admin/rewards/redemptions', [
            'title'    => 'Redemptions',
            'result'   => $result,
            'filters'  => $filters,
            'statuses' => ['pending', 'fulfilled', 'cancelled'],
        ]);
    }

    public function fulfil(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.fulfil');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $note     = mb_substr(trim((string) $request->input('note', '')), 0, 500);

        try {
            $this->service()->fulfil($id, $tenantId, Session::userId(), $note);
            Session::flash('success', 'Redemption fulfilled.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        return $response->redirect('/rewards/redemptions');
    }

    public function cancelRedemption(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('rewards.fulfil');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $reason   = mb_substr(trim((string) $request->input('reason', '')), 0, 500);

        try {
            $this->service()->cancelRedemption($id, $tenantId, $reason);
            Session::flash('success', 'Redemption cancelled and points refunded.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        return $response->redirect('/rewards/redemptions');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function triggerEvents(): array
    {
        return [
            'collection_completed' => 'Collection completed',
            'invoice_paid'         => 'Invoice paid',
            'referral_registered'  => 'Referred customer registered',
            'report_dumping'       => 'Dumping report submitted',
            'profile_complete'     => 'Profile completed',
        ];
    }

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
