<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};

/**
 * CountyLevyController — county levy rules and monthly levy reports.
 *
 * County levies are per-tonne charges applied to waste records based on:
 *   waste category, waste type, disposal facility, or a flat rate.
 *
 * Schema: county_levies table (see schema.sql Section 13)
 * Permissions:
 *   levies.view   → read reports
 *   levies.manage → create / edit levy rules
 */
class CountyLevyController
{
    // ── Rules index ───────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('levies.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $rules = $db->select(
            "SELECT cl.id, cl.tenant_id, cl.operator_tenant_id, cl.type AS levy_type,
                    cl.rate AS rate_minor_per_kg, cl.currency_code,
                    cl.effective_from, cl.effective_until AS effective_to,
                    cl.is_active, cl.created_at, NULL AS category_name
             FROM county_levies cl
             WHERE cl.tenant_id=?
             ORDER BY cl.effective_from DESC, cl.type ASC",
            [$tenantId]
        );

        $currency = $request->get('tenant')->currencyCode();

        // This month summary
        $monthSummary = $db->selectOne(
            "SELECT
                COALESCE(SUM(wr.weight_kg),0) AS total_kg,
                COALESCE(SUM(wr.levy_amount_minor),0) AS total_levy_minor
             FROM waste_records wr
             WHERE wr.tenant_id=?
                             AND YEAR(wr.trip_date)=YEAR(CURDATE())
                             AND MONTH(wr.trip_date)=MONTH(CURDATE())",
            [$tenantId]
        );

        return $this->view($response, $request, 'admin/levies/index', [
            'title'        => 'County Levies',
            'rules'        => $rules,
            'currency'     => $currency,
            'monthSummary' => $monthSummary,
            'errors'       => [],
            'old'          => [],
        ]);
    }

    // ── Create / Update rule ──────────────────────────────────────────────────

    public function storeRule(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('levies.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $data = [
            'levy_type'         => $request->input('levy_type', 'percentage'),
            'rate_minor_per_kg' => (int)round((float)$request->input('rate_per_tonne', 0) * 10),
            'currency_code'     => $request->get('tenant')->currencyCode(),
            'effective_from'    => $request->input('effective_from', date('Y-m-01')),
            'effective_to'      => $request->input('effective_to') ?: null,
            'applies_to'        => 'all_payments',
            'is_active'         => $request->bool('is_active', false) ? 1 : 0,
        ];

        if ((int)$data['rate_minor_per_kg'] <= 0) {
            Session::flash('error', 'Rate must be greater than zero.');
            return $response->redirect('/levies');
        }

        $db->insert(
            "INSERT INTO county_levies
                (tenant_id, operator_tenant_id, type, rate, currency_code,
                 applies_to, effective_from, effective_until, is_active, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,NOW())",
            [
                $tenantId,
                $tenantId,
                $data['levy_type'],
                $data['rate_minor_per_kg'] / 10,
                $data['currency_code'],
                $data['applies_to'],
                $data['effective_from'],
                $data['effective_to'],
                $data['is_active'],
            ]
        );

        Session::flash('success', 'Levy rule added.');
        return $response->redirect('/levies');
    }

    public function deleteRule(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('levies.manage');
        Database::getInstance()->statement(
            "DELETE FROM county_levies WHERE id=? AND tenant_id=?",
            [(int)$request->route('id'), $request->get('tenant')->id()]
        );
        Session::flash('success', 'Rule removed.');
        return $response->redirect('/levies');
    }

    // ── Monthly levy report ───────────────────────────────────────────────────

    public function report(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('levies.view');
        $tenantId = $request->get('tenant')->id();
        $month    = $request->input('month', date('Y-m'));
        $db       = Database::getInstance();

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            Session::flash('error', 'Month must use YYYY-MM format.');
            return $response->redirect('/levies');
        }
        [$year, $mon] = array_map('intval', explode('-', $month));

        // Per-category breakdown
        $rows = $db->select(
            "SELECT
                wc.name AS category_name,
                SUM(wr.weight_kg) AS total_kg,
                COALESCE(SUM(wr.levy_amount_minor),0) AS levy_minor,
                COUNT(*) AS record_count
             FROM waste_records wr
             LEFT JOIN waste_categories wc ON wc.id = wr.waste_category_id
             WHERE wr.tenant_id=? AND YEAR(wr.trip_date)=? AND MONTH(wr.trip_date)=?
             GROUP BY wr.waste_category_id, wc.name
             ORDER BY total_kg DESC",
            [$tenantId, $year, $mon]
        );

        // Per-facility breakdown
        $byFacility = $db->select(
            "SELECT
                COALESCE(df.name,'Unknown') AS facility_name,
                SUM(wr.weight_kg) AS total_kg,
                COALESCE(SUM(wr.levy_amount_minor),0) AS levy_minor
             FROM waste_records wr
             LEFT JOIN disposal_facilities df ON df.id = wr.facility_id
             WHERE wr.tenant_id=? AND YEAR(wr.trip_date)=? AND MONTH(wr.trip_date)=?
             GROUP BY wr.facility_id, df.name
             ORDER BY total_kg DESC",
            [$tenantId, $year, $mon]
        );

        $totals = [
            'total_kg'    => array_sum(array_column($rows, 'total_kg')),
            'levy_minor'  => array_sum(array_column($rows, 'levy_minor')),
            'records'     => array_sum(array_column($rows, 'record_count')),
        ];

        return $this->view($response, $request, 'admin/levies/report', [
            'title'      => 'Levy Report — ' . $month,
            'rows'       => $rows,
            'byFacility' => $byFacility,
            'totals'     => $totals,
            'month'      => $month,
            'currency'   => $request->get('tenant')->currencyCode(),
        ]);
    }

    /**
     * Recalculate levy amounts on waste records for a given month.
     * Uses the matching active county_levy rule at the time of recording.
     */
    public function recalculate(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('levies.manage');
        $tenantId = $request->get('tenant')->id();
        $month    = $request->input('month', date('Y-m'));
        $db       = Database::getInstance();

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            Session::flash('error', 'Month must use YYYY-MM format.');
            return $response->redirect('/levies/report');
        }
        [$year, $mon] = array_map('intval', explode('-', $month));

        $records = $db->select(
            "SELECT wr.id, wr.waste_category_id, wr.weight_kg, wr.trip_date
             FROM waste_records wr
             WHERE wr.tenant_id=? AND YEAR(wr.trip_date)=? AND MONTH(wr.trip_date)=?",
            [$tenantId, $year, $mon]
        );

        $updated = 0;
        foreach ($records as $rec) {
            $rule = $db->selectOne(
                "SELECT id, rate, type, effective_from, effective_until
                 FROM county_levies
                 WHERE tenant_id=? AND is_active=1
                   AND effective_from <= ?
                   AND (effective_until IS NULL OR effective_until >= ?)
                 ORDER BY effective_from DESC LIMIT 1",
                [$tenantId, $rec['trip_date'], $rec['trip_date']]
            );

            if (!$rule || $rule['type'] !== 'fixed' || $rec['weight_kg'] === null) {
                $db->statement("UPDATE waste_records SET levy_amount_minor=0, levy_rule_id=?, levy_calculated_at=NOW() WHERE id=? AND tenant_id=?", [$rule['id'] ?? null, $rec['id'], $tenantId]);
                continue;
            }
            $amountMinor = max(0, (int) round((float) $rec['weight_kg'] * (float) $rule['rate']));
            $updated += $db->statement(
                "UPDATE waste_records SET levy_amount_minor=?, levy_rule_id=?, levy_calculated_at=NOW() WHERE id=? AND tenant_id=?",
                [$amountMinor, $rule['id'], $rec['id'], $tenantId]
            );
        }

        Session::flash('success', "Saved levy calculations for {$updated} weighted waste records in {$month}. Percentage rules require a monetary assessment base and were not treated as per-kilogram rates.");
        return $response->redirect('/levies/report?month=' . urlencode($month));
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        // Build request context before including the page, since template variables
        // share this scope and may otherwise overwrite local helper variables.
        $context = [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ];

        $file = base_path("app/Views/{$view}.php");
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$view}");
        }

        ob_start();
        extract(array_merge($data, $context), EXTR_SKIP);
        try {
            include $file;
            $content = (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return $res->view('layouts/app', array_merge($data, $context, [
            'content' => $content,
        ]));
    }
}
