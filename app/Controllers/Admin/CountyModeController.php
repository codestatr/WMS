<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response};

/**
 * CountyModeController — aggregate dashboard for county/regulator tenants.
 *
 * A county tenant (type = 'county') oversees multiple operator tenants
 * within its admin_area_id. This controller provides read-only aggregate
 * views across all operators in the county.
 *
 * Access: only accessible when tenant.type = 'county' or 'platform'.
 * Permissions: county.view
 *
 * [VERIFY] data-sharing agreements between operators and county before
 * exposing cross-tenant data in production.
 */
class CountyModeController
{
    // ── Dashboard ─────────────────────────────────────────────────────────────

    public function dashboard(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('county.view');
        $tenant   = $request->get('tenant');
        $db       = Database::getInstance();
        $areaId   = $tenant->adminAreaId(); // county's admin_area_id

        // Operators in this county
        $operators = $this->operatorsInCounty($db, $areaId);
        $opIds     = array_column($operators, 'id');

        if (empty($opIds)) {
            return $this->view($response, $request, 'admin/county/dashboard', [
                'title'     => 'County Dashboard',
                'operators' => [],
                'kpis'      => [],
                'waste'     => [],
                'levies'    => [],
                'permits'   => [],
            ]);
        }

        $placeholders = implode(',', array_fill(0, count($opIds), '?'));

        // Aggregate KPIs across all operators
        $kpis = $db->selectOne(
            "SELECT
                (SELECT COUNT(*) FROM customers  WHERE tenant_id IN ({$placeholders}) AND deleted_at IS NULL) AS total_customers,
                (SELECT COUNT(*) FROM subscriptions WHERE tenant_id IN ({$placeholders}) AND status='active') AS active_subs,
                (SELECT COALESCE(SUM(amount_minor),0) FROM payments WHERE tenant_id IN ({$placeholders}) AND status='completed' AND MONTH(received_at)=MONTH(CURDATE()) AND YEAR(received_at)=YEAR(CURDATE())) AS revenue_month,
                (SELECT COUNT(*) FROM collection_tasks WHERE tenant_id IN ({$placeholders}) AND status='completed' AND DATE(collected_at)=CURDATE()) AS collections_today,
                (SELECT COALESCE(SUM(weight_kg),0) FROM waste_records WHERE tenant_id IN ({$placeholders}) AND MONTH(trip_date)=MONTH(CURDATE()) AND YEAR(trip_date)=YEAR(CURDATE())) AS waste_month_kg",
            array_merge($opIds, $opIds, $opIds, $opIds, $opIds)
        );

        // Waste by operator this month
        $waste = $db->select(
            "SELECT t.name AS operator_name, COALESCE(SUM(wr.weight_kg),0) AS kg,
                    0 AS levy_minor
             FROM tenants t
             LEFT JOIN waste_records wr ON wr.tenant_id=t.id
                 AND MONTH(wr.trip_date)=MONTH(CURDATE()) AND YEAR(wr.trip_date)=YEAR(CURDATE())
             WHERE t.id IN ({$placeholders})
             GROUP BY t.id, t.name ORDER BY kg DESC",
            $opIds
        );

        // Levy summary this month
        $levies = $db->selectOne(
            "SELECT 0 AS total_levy,
                    COALESCE(SUM(weight_kg),0) AS total_kg
             FROM waste_records
             WHERE tenant_id IN ({$placeholders})
               AND MONTH(trip_date)=MONTH(CURDATE()) AND YEAR(trip_date)=YEAR(CURDATE())",
            $opIds
        );

        // Expiring permits across operators
        $permits = $db->select(
            "SELECT p.permit_type, p.permit_number, p.expires_at AS expiry_date,
                    NULL AS holder_name, t.name AS operator_name
             FROM permits p JOIN tenants t ON t.id=p.tenant_id
             WHERE p.tenant_id IN ({$placeholders}) AND p.status='active'
               AND p.expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY)
             ORDER BY p.expires_at ASC LIMIT 10",
            $opIds
        );

        $currency = $tenant->currencyCode();

        return $this->view($response, $request, 'admin/county/dashboard', [
            'title'     => 'County Dashboard',
            'operators' => $operators,
            'kpis'      => $kpis ?? [],
            'waste'     => $waste,
            'levies'    => $levies ?? [],
            'permits'   => $permits,
            'currency'  => $currency,
        ]);
    }

    // ── Operator list ─────────────────────────────────────────────────────────

    public function operators(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('county.view');
        $dbConn = Database::getInstance();
        $areaId = $request->get('tenant')->adminAreaId();

        $operators = $this->operatorsInCounty($dbConn, $areaId);

        // Per-operator stats
        foreach ($operators as &$op) {
            $id = (int)$op['id'];
            $op['customer_count']    = (int)$dbConn->scalar("SELECT COUNT(*) FROM customers WHERE tenant_id=? AND deleted_at IS NULL",[$id]);
            $op['active_subs']       = (int)$dbConn->scalar("SELECT COUNT(*) FROM subscriptions WHERE tenant_id=? AND status='active'",[$id]);
            $op['month_revenue']     = (int)$dbConn->scalar("SELECT COALESCE(SUM(amount_minor),0) FROM payments WHERE tenant_id=? AND status='completed' AND MONTH(received_at)=MONTH(CURDATE()) AND YEAR(received_at)=YEAR(CURDATE())",[$id]);
        }
        unset($op);

        return $this->view($response, $request, 'admin/county/operators', [
            'title'     => 'Operators in County',
            'operators' => $operators,
            'currency'  => $request->get('tenant')->currencyCode(),
        ]);
    }

    // ── Compliance report ─────────────────────────────────────────────────────

    public function compliance(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('county.view');
        $db     = Database::getInstance();
        $areaId = $request->get('tenant')->adminAreaId();
        $month  = $request->input('month', date('Y-m'));

        $operators = $this->operatorsInCounty($db, $areaId);
        $opIds     = array_column($operators, 'id');

        $rows = [];
        if (!empty($opIds)) {
            [$year, $mon] = array_map('intval', explode('-', $month));
            $ph = implode(',', array_fill(0, count($opIds), '?'));

            $rows = $db->select(
                "SELECT t.name AS operator_name,
                        COUNT(DISTINCT c.id) AS customers,
                        SUM(CASE WHEN ct.status='completed' THEN 1 ELSE 0 END) AS completed_tasks,
                        SUM(CASE WHEN ct.status='missed' THEN 1 ELSE 0 END) AS missed_tasks,
                        COALESCE(SUM(wr.weight_kg),0) AS waste_kg,
                        0 AS levy_minor
                 FROM tenants t
                 LEFT JOIN customers c ON c.tenant_id=t.id AND c.deleted_at IS NULL
                 LEFT JOIN collection_tasks ct ON ct.tenant_id=t.id
                     AND YEAR(ct.created_at)=? AND MONTH(ct.created_at)=?
                 LEFT JOIN waste_records wr ON wr.tenant_id=t.id
                     AND YEAR(wr.trip_date)=? AND MONTH(wr.trip_date)=?
                 WHERE t.id IN ({$ph})
                 GROUP BY t.id, t.name ORDER BY t.name",
                array_merge([$year,$mon,$year,$mon], $opIds)
            );
        }

        return $this->view($response, $request, 'admin/county/compliance', [
            'title'    => 'Compliance Report — '.$month,
            'rows'     => $rows,
            'month'    => $month,
            'currency' => $request->get('tenant')->currencyCode(),
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function operatorsInCounty(Database $db, ?int $areaId): array
    {
        if (!$areaId) {
            return $db->select(
                "SELECT id,name,slug,status,currency_code FROM tenants
                 WHERE type='operator' AND status='active' AND deleted_at IS NULL
                 ORDER BY name",
                []
            );
        }
        return $db->select(
            "SELECT id,name,slug,status,currency_code FROM tenants
             WHERE type='operator' AND status='active' AND deleted_at IS NULL
               AND admin_area_id=?
             ORDER BY name",
            [$areaId]
        );
    }

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        $templatePath = dirname(__DIR__, 2) . '/Views/' . str_replace('.', '/', $view) . '.php';

        if (!file_exists($templatePath)) {
            return $res->view('layouts/app', array_merge($data, [
                'locale' => $req->get('locale','en'),
                'isRtl'  => $req->get('is_rtl',false),
                'tenant' => $req->get('tenant'),
                'user'   => $req->get('user'),
                'gate'   => $req->get('gate'),
                'content' => '<div class="card p-4">View not found: ' . e($view) . '</div>',
            ]));
        }

        ob_start();
        extract($data, EXTR_SKIP);
        include $templatePath;
        $content = ob_get_clean();

        return $res->view('layouts/app', array_merge($data, [
            'locale' => $req->get('locale','en'),
            'isRtl'  => $req->get('is_rtl',false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
            'content' => $content,
        ]));
    }
}
