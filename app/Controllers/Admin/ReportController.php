<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response};
use App\Services\ReportService;

/**
 * ReportController — admin reports with CSV export.
 *
 * Routes:
 *   GET /reports                → landing page (links to each report)
 *   GET /reports/revenue        → revenue by month, customer, plan
 *   GET /reports/collections    → collection performance by route / daily
 *   GET /reports/aging          → accounts-receivable aging
 *   GET /reports/waste          → waste tonnage by category / month
 *   GET /reports/routes         → route efficiency table
 *
 *   GET /reports/revenue/export     → CSV
 *   GET /reports/collections/export → CSV
 *   GET /reports/aging/export       → CSV
 *   GET /reports/waste/export       → CSV
 *   GET /reports/routes/export      → CSV
 *
 * Permissions: reports.view
 */
class ReportController
{
    private function svc(): ReportService
    {
        return new ReportService(Database::getInstance());
    }

    // ── Landing ───────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('reports.view');
        $tenantId = $request->get('tenant')->id();
        $svc      = $this->svc();

        $subSummary = $svc->subscriptionSummary($tenantId);

        return $this->view($response, $request, 'admin/reports/index', [
            'title'      => 'Reports',
            'subSummary' => $subSummary,
            'currency'   => $request->get('tenant')->currencyCode(),
        ]);
    }

    // ── Revenue ───────────────────────────────────────────────────────────────

    public function revenue(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('reports.view');
        $tenantId = $request->get('tenant')->id();
        [$from, $to] = $this->dateRange($request, '-12 months');
        $svc      = $this->svc();
        $currency = $request->get('tenant')->currencyCode();

        $byMonth    = $svc->revenueByMonth($tenantId, $from, $to);
        $byCustomer = $svc->revenueByCustomer($tenantId, $from, $to, 30);
        $byPlan     = $svc->revenueByPlan($tenantId, $from, $to);

        if ($request->input('export') === 'csv') {
            return $this->csvResponse(
                'revenue-by-customer-' . $from . '.csv',
                ['Name', 'Phone', 'Type', 'Paid (' . $currency . ')', 'Outstanding (' . $currency . ')'],
                $byCustomer,
                [
                    'paid_minor'        => fn($v) => number_format($v / 100, 2),
                    'outstanding_minor' => fn($v) => number_format($v / 100, 2),
                ],
                $response,
                $request
            );
        }
        if ($request->input('export') === 'pdf') {
            return $this->pdfResponse('revenue-report', 'Revenue Report', $byCustomer, $response, $request);
        }

        return $this->view($response, $request, 'admin/reports/revenue', [
            'title'      => 'Revenue Report',
            'from'       => $from,
            'to'         => $to,
            'byMonth'    => $byMonth,
            'byCustomer' => $byCustomer,
            'byPlan'     => $byPlan,
            'currency'   => $currency,
        ]);
    }

    // ── Collections ───────────────────────────────────────────────────────────

    public function collections(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('reports.view');
        $tenantId = $request->get('tenant')->id();
        [$from, $to] = $this->dateRange($request, '-30 days');
        $svc      = $this->svc();

        $byRoute  = $svc->collectionByRoute($tenantId, $from, $to);
        $byDay    = $svc->dailyCollectionSummary($tenantId, $from, $to);

        if ($request->input('export') === 'csv') {
            return $this->csvResponse(
                'collections-by-route-' . $from . '.csv',
                ['Route', 'Zone', 'Total Tasks', 'Completed', 'Missed', 'Skipped', 'Completion %'],
                $byRoute,
                [],
                $response,
                $request
            );
        }
        if ($request->input('export') === 'pdf') {
            return $this->pdfResponse('collections-report', 'Collection Performance', $byRoute, $response, $request);
        }

        return $this->view($response, $request, 'admin/reports/collections', [
            'title'   => 'Collection Performance',
            'from'    => $from,
            'to'      => $to,
            'byRoute' => $byRoute,
            'byDay'   => $byDay,
        ]);
    }

    // ── Aging ─────────────────────────────────────────────────────────────────

    public function aging(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('reports.view');
        $tenantId = $request->get('tenant')->id();
        $svc      = $this->svc();
        $currency = $request->get('tenant')->currencyCode();
        $rows     = $svc->customerAging($tenantId);

        if ($request->input('export') === 'csv') {
            return $this->csvResponse(
                'aging-' . date('Y-m-d') . '.csv',
                ['Customer', 'Phone', 'Type', 'Current', '1–30 days', '31–60 days', '61–90 days', '90+ days', 'Total'],
                $rows,
                array_fill_keys(
                    ['current_minor','days_1_30','days_31_60','days_61_90','days_90_plus','total_outstanding'],
                    fn($v) => number_format($v / 100, 2)
                ),
                $response,
                $request
            );
        }
        if ($request->input('export') === 'pdf') {
            return $this->pdfResponse('aging-report', 'Customer Aging', $rows, $response, $request);
        }

        // Aging summary totals
        $totals = [
            'current_minor'    => array_sum(array_column($rows, 'current_minor')),
            'days_1_30'        => array_sum(array_column($rows, 'days_1_30')),
            'days_31_60'       => array_sum(array_column($rows, 'days_31_60')),
            'days_61_90'       => array_sum(array_column($rows, 'days_61_90')),
            'days_90_plus'     => array_sum(array_column($rows, 'days_90_plus')),
            'total_outstanding'=> array_sum(array_column($rows, 'total_outstanding')),
        ];

        return $this->view($response, $request, 'admin/reports/aging', [
            'title'    => 'Customer Aging',
            'rows'     => $rows,
            'totals'   => $totals,
            'currency' => $currency,
            'asOf'     => date('Y-m-d'),
        ]);
    }

    // ── Waste ─────────────────────────────────────────────────────────────────

    public function waste(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('reports.view');
        $tenantId = $request->get('tenant')->id();
        [$from, $to] = $this->dateRange($request, '-3 months');
        $svc      = $this->svc();
        $currency = $request->get('tenant')->currencyCode();

        $byCategory   = $svc->wasteSummary($tenantId, $from, $to);
        $byMonth      = $svc->monthlyWaste($tenantId, $from, $to);

        $totalKg   = array_sum(array_column($byCategory, 'total_kg'));
        $totalLevy = array_sum(array_column($byCategory, 'levy_minor'));

        if ($request->input('export') === 'csv') {
            return $this->csvResponse(
                'waste-' . $from . '.csv',
                ['Category', 'Records', 'Weight (kg)', 'Levy (' . $currency . ')'],
                $byCategory,
                [
                    'total_kg'    => fn($v) => number_format((float)$v, 2),
                    'levy_minor'  => fn($v) => number_format($v / 100, 2),
                ],
                $response,
                $request
            );
        }
        if ($request->input('export') === 'pdf') {
            return $this->pdfResponse('waste-report', 'Waste Summary', $byCategory, $response, $request);
        }

        return $this->view($response, $request, 'admin/reports/waste', [
            'title'      => 'Waste Summary',
            'from'       => $from,
            'to'         => $to,
            'byCategory' => $byCategory,
            'byMonth'    => $byMonth,
            'totalKg'    => $totalKg,
            'totalLevy'  => $totalLevy,
            'currency'   => $currency,
        ]);
    }

    // ── Routes efficiency ─────────────────────────────────────────────────────

    public function routes(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('reports.view');
        $tenantId = $request->get('tenant')->id();
        [$from, $to] = $this->dateRange($request, '-30 days');
        $svc      = $this->svc();

        $rows = $svc->collectionByRoute($tenantId, $from, $to);

        if ($request->input('export') === 'csv') {
            return $this->csvResponse(
                'routes-efficiency-' . $from . '.csv',
                ['Route', 'Zone', 'Total', 'Completed', 'Missed', 'Skipped', 'Completion %'],
                $rows,
                [],
                $response,
                $request
            );
        }
        if ($request->input('export') === 'pdf') {
            return $this->pdfResponse('routes-report', 'Route Efficiency', $rows, $response, $request);
        }

        return $this->view($response, $request, 'admin/reports/routes', [
            'title' => 'Route Efficiency',
            'from'  => $from,
            'to'    => $to,
            'rows'  => $rows,
        ]);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /** Parse from/to from request, defaulting to strtotime offset from today. */
    private function dateRange(Request $request, string $defaultFrom): array
    {
        $from = $request->input('from') ?: date('Y-m-d', strtotime($defaultFrom));
        $to   = $request->input('to')   ?: date('Y-m-d');
        // Sanitise
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-d', strtotime($defaultFrom));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = date('Y-m-d');
        return [$from, $to];
    }

    private function csvResponse(
        string   $filename,
        array    $headers,
        array    $rows,
        array    $formatters,
        Response $response,
        Request $request
    ): Response {
        $reportTitle = ucwords(str_replace(['-', '_'], ' ', pathinfo($filename, PATHINFO_FILENAME)));
        $csv = wms_branded_csv(ReportService::toCsv($headers, $rows, $formatters), $reportTitle, $request->get('tenant'));
        $filename = wms_branded_filename($filename, $request->get('tenant'));
        return $response
            ->header('Content-Type', 'text/csv; charset=utf-8')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"")
            ->binary($csv, 'text/csv; charset=utf-8');
    }

    private function pdfResponse(string $baseName, string $title, array $rows, Response $response, Request $request): Response
    {
        $tenantName = wms_brand_name($request->get('tenant'));
        $safeTenant = preg_replace('/[^A-Za-z0-9]+/', '-', trim($tenantName));
        $safeTenant = trim($safeTenant, '-') ?: 'wms';
        $filename = $baseName . '-' . strtolower($safeTenant) . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.pdf';
        $headers = !empty($rows) ? array_keys($rows[0]) : ['Result'];
        $pdfText = \theme_color('text');
        $brand = \theme_color('sidebar-active-bg');
        $surface = \theme_color('surface');
        $border = \theme_color('surface-border');
        $surfaceTint = \theme_color('surface-tint');
        $html = <<<HTML
<!doctype html><html><head><meta charset="UTF-8"><style>
body{font-family:Arial,sans-serif;color:{$pdfText};font-size:10px}
h1{color:{$brand};font-size:18px;border-bottom:2px solid {$brand};padding-bottom:8px}
table{width:100%;border-collapse:collapse}
th{background:{$brand};color:{$surface};text-align:left}
th,td{padding:5px;border:1px solid {$border}}
tr:nth-child(even){background:{$surfaceTint}}
</style></head><body>
HTML;
        $html .= '<h1>' . e($title) . ' - ' . e($tenantName) . '</h1><p>Generated ' . e(date('Y-m-d H:i:s')) . '</p><table><thead><tr>';
        foreach ($headers as $header) $html .= '<th>' . e(ucwords(str_replace('_', ' ', (string)$header))) . '</th>';
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($headers as $header) $html .= '<td>' . e((string)($row[$header] ?? '')) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table></body></html>';

        $html = \App\Services\PdfBranding::decorate($html, $request->get('tenant'), $title);
        $dompdf = new \Dompdf\Dompdf(['enable_remote' => false]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $pdf = $dompdf->output();
        $exportDir = storage_path('exports');
        if (!is_dir($exportDir)) mkdir($exportDir, 0750, true);
        file_put_contents($exportDir . DIRECTORY_SEPARATOR . $filename, $pdf);

        return $response->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->binary($pdf, 'application/pdf');
    }

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'gate'   => $req->get('gate'),
            'locale' => $req->get('locale', 'en'),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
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
