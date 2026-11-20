<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Adapters\Payment\AdapterRegistry;
use App\Core\{Database, Logger, Request, Response, Session};
use App\Services\{PayoutService, SecretsService};

/**
 * PayoutController — payout batch management.
 *
 * Permissions:
 *   index / show  → payouts.view
 *   create        → payouts.manage
 *   approve       → payouts.approve
 *   disburse      → payouts.approve
 *   mark_paid     → payouts.approve
 *   export        → payouts.view
 */
class PayoutController
{
    // ── Index ─────────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.view');
        $tenantId = $request->get('tenant')->id();

        $filters  = $request->only(['status', 'from', 'to']);
        $page     = max(1, (int) $request->input('page', 1));
        $service  = $this->service($tenantId);
        $result   = $service->paginate($tenantId, $filters, $page);
        $currency = $request->get('tenant')->currencyCode();

        // Summary totals
        $db     = Database::getInstance();
        $totals = $db->selectOne(
            "SELECT
                COALESCE(SUM(CASE WHEN status='paid' THEN total_minor END),0)    AS paid_total,
                COALESCE(SUM(CASE WHEN status='pending_approval' THEN total_minor END),0) AS pending_total,
                COALESCE(SUM(CASE WHEN status IN ('partial','failed') THEN total_minor END),0) AS failed_total
             FROM payout_batches WHERE tenant_id=?",
            [$tenantId]
        );

        // Show finance every pending earning that is not already reserved in a batch.
        $pendingEarnings = $db->select(
            "SELECT ce.id, ce.collector_id, ce.type, ce.description, ce.amount_minor,
                    ce.currency_code, ce.created_at, u.name AS collector_name, c.phone
             FROM collector_earnings ce
             JOIN collectors c ON c.id=ce.collector_id AND c.tenant_id=ce.tenant_id
             JOIN users u ON u.id=c.user_id
             WHERE ce.tenant_id=? AND ce.status='pending' AND ce.payout_batch_id IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM payout_items pi
                   WHERE pi.tenant_id=ce.tenant_id AND FIND_IN_SET(ce.id, pi.earning_ids)>0
               )
             ORDER BY ce.created_at ASC, ce.id ASC LIMIT 200",
            [$tenantId]
        );
        $pendingEarningsSummary = $db->selectOne(
            "SELECT COUNT(*) AS earning_count, COALESCE(SUM(ce.amount_minor),0) AS total_minor
             FROM collector_earnings ce
             WHERE ce.tenant_id=? AND ce.status='pending' AND ce.payout_batch_id IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM payout_items pi
                   WHERE pi.tenant_id=ce.tenant_id AND FIND_IN_SET(ce.id, pi.earning_ids)>0
               )",
            [$tenantId]
        );

        return $this->view($response, $request, 'admin/payouts/index', [
            'title'    => 'Payout Batches',
            'result'   => $result,
            'filters'  => $filters,
            'currency' => $currency,
            'totals'   => $totals,
            'pendingEarnings' => $pendingEarnings,
            'pendingEarningsSummary' => $pendingEarningsSummary,
            'statuses' => ['draft','pending_approval','approved','processing','paid','partial','failed'],
        ]);
    }

    // ── Show ──────────────────────────────────────────────────────────────────

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.view');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $service  = $this->service($tenantId);
        $batch    = $service->getBatch($id, $tenantId);

        if (!$batch) return $response->status(404)->view('errors/404');

        return $this->view($response, $request, 'admin/payouts/show', [
            'title'    => 'Payout Batch ' . $batch['reference'],
            'batch'    => $batch,
            'currency' => $request->get('tenant')->currencyCode(),
        ]);
    }

    // ── Create / Store ────────────────────────────────────────────────────────

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.manage');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        // Show preview of pending earnings by period
        $pendingRange = $db->selectOne(
            "SELECT MIN(DATE(ce.created_at)) AS first_pending, MAX(DATE(ce.created_at)) AS last_pending
             FROM collector_earnings ce
             WHERE ce.tenant_id=? AND ce.status='pending' AND ce.payout_batch_id IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM payout_items pi
                   WHERE pi.tenant_id=ce.tenant_id AND FIND_IN_SET(ce.id, pi.earning_ids)>0
               )",
            [$tenantId]
        );
        $from = $request->input('from', $pendingRange['first_pending'] ?: date('Y-m-01'));
        $to   = $request->input('to', $pendingRange['last_pending'] ?: date('Y-m-d'));

        $preview = $db->select(
            "SELECT c.id AS collector_id, u.name, c.phone,
                    SUM(ce.amount_minor) AS total_minor,
                    COUNT(*) AS earning_count
             FROM collector_earnings ce
             JOIN collectors c ON c.id = ce.collector_id
             JOIN users u ON u.id = c.user_id
             WHERE ce.tenant_id=? AND ce.status='pending'
               AND ce.payout_batch_id IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM payout_items pi
                   WHERE pi.tenant_id=ce.tenant_id AND FIND_IN_SET(ce.id, pi.earning_ids)>0
               )
               AND DATE(ce.created_at) BETWEEN ? AND ?
             GROUP BY c.id, u.name, c.phone
             ORDER BY u.name ASC",
            [$tenantId, $from, $to]
        );

        $grandTotal = array_sum(array_column($preview, 'total_minor'));

        return $this->view($response, $request, 'admin/payouts/create', [
            'title'      => 'Create Payout Batch',
            'from'       => $from,
            'to'         => $to,
            'preview'    => $preview,
            'grandTotal' => $grandTotal,
            'currency'   => $request->get('tenant')->currencyCode(),
            'errors'     => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.manage');
        $tenantId = $request->get('tenant')->id();
        $userId   = Session::userId();

        $from = trim((string) $request->input('period_start', ''));
        $to   = trim((string) $request->input('period_end',   ''));

        if (!$from || !$to || $from > $to) {
            Session::flash('error', 'Invalid period dates.');
            return $response->redirect('/payouts/create');
        }

        try {
            $batchId = $this->service($tenantId)->createBatch($tenantId, $from, $to, $userId);
            Session::flash('success', 'Payout batch created as draft. Review and submit for approval.');
            return $response->redirect("/payouts/{$batchId}");
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            return $response->redirect('/payouts/create?from=' . urlencode($from) . '&to=' . urlencode($to));
        }
    }

    // ── Workflow actions ──────────────────────────────────────────────────────

    public function submit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        try {
            $this->service($tenantId)->submitForApproval($id, $tenantId, Session::userId());
            Session::flash('success', 'Batch submitted for approval.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        return $response->redirect("/payouts/{$id}");
    }

    public function approve(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.approve');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        try {
            $this->service($tenantId)->approve($id, $tenantId, Session::userId());
            Session::flash('success', 'Batch approved. Ready to disburse.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        return $response->redirect("/payouts/{$id}");
    }

    public function reject(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.approve');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $reason   = trim((string) $request->input('reason', ''));

        $this->service($tenantId)->reject($id, $tenantId, Session::userId(), $reason);
        Session::flash('warning', 'Batch returned to draft.');
        return $response->redirect("/payouts/{$id}");
    }

    public function disburse(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.approve');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        try {
            $result = $this->service($tenantId)->disburse($id, $tenantId);
            $msg    = "Disbursed: {$result['paid']} paid, {$result['failed']} failed. Status: {$result['status']}.";
            if ($result['failed'] > 0) {
                Session::flash('warning', $msg);
            } else {
                Session::flash('success', $msg);
            }
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        return $response->redirect("/payouts/{$id}");
    }

    public function retryFailed(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.approve');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');

        try {
            $result = $this->service($tenantId)->retryFailed($id, $tenantId);
            Session::flash('info', "Retry: {$result['paid']} paid, {$result['failed']} failed.");
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        return $response->redirect("/payouts/{$id}");
    }

    public function markItemPaid(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.approve');
        $tenantId = $request->get('tenant')->id();
        $batchId  = (int) $request->route('id');
        $itemId   = (int) $request->route('item_id');

        $method    = trim((string) $request->input('method', 'manual'));
        $reference = trim((string) $request->input('reference', ''));

        try {
            $this->service($tenantId)->markItemPaidManually(
                $itemId, $tenantId, $method, $reference, Session::userId()
            );
            Session::flash('success', 'Bank transfer recorded. The payout item and linked collector earnings are now marked paid.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        return $response->redirect("/payouts/{$batchId}");
    }

    // ── Export ────────────────────────────────────────────────────────────────

    public function export(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payouts.view');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $service  = $this->service($tenantId);
        $batch    = $service->getBatch($id, $tenantId);

        if (!$batch) return $response->status(404)->view('errors/404');

        $currency = $request->get('tenant')->currencyCode();
        $rows     = [['Collector', 'Phone', 'Amount (' . $currency . ')', 'Status', 'Provider Ref', 'Paid At']];
        foreach ($batch['items'] as $item) {
            $rows[] = [
                $item['collector_name'],
                $item['collector_phone'],
                number_format((int)$item['amount_minor'] / 100, 2),
                $item['status'],
                $item['provider_ref'] ?? '',
                $item['paid_at'] ?? '',
            ];
        }

        $csv = '';
        foreach ($rows as $row) {
            $csv .= implode(',', array_map(fn($v) => '"' . str_replace('"', '""', (string)$v) . '"', $row)) . "\n";
        }

        $csv = wms_branded_csv($csv, 'Payout ' . $batch['reference'], $request->get('tenant'));
        $filename = wms_branded_filename('payout-' . $batch['reference'] . '.csv', $request->get('tenant'));
        return $response
            ->header('Content-Type', 'text/csv; charset=utf-8')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"")
            ->binary($csv, 'text/csv; charset=utf-8');
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function service(int $tenantId): PayoutService
    {
        $db      = Database::getInstance();
        $secrets = new SecretsService($db, env('SECRETS_KEY', str_repeat('0', 64)));
        $adapters = new AdapterRegistry($db, $secrets);
        $logger   = Logger::getInstance();
        return new PayoutService($db, $adapters, $logger);
    }

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) {
            include $file;
        }
        $content = ob_get_clean();

        return $res->view('layouts/app', array_merge($data, [
            'content' => $content,
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
    }
}
