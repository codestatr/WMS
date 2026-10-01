<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Request, Response};

/**
 * SmsAdminController — outbox log, delivery reports, monthly cost, opt-out list.
 */
class SmsAdminController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.view');
        $tenantId = $request->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $page     = max(1, (int) $request->input('page', 1));
        $perPage  = 30;
        $filters  = $request->only(['status', 'from', 'to']);

        $where    = 'tenant_id = ?';
        $bindings = [$tenantId];
        if (!empty($filters['status'])) { $where .= ' AND status = ?'; $bindings[] = $filters['status']; }
        if (!empty($filters['from']))   { $where .= ' AND created_at >= ?'; $bindings[] = $filters['from']; }
        if (!empty($filters['to']))     { $where .= ' AND created_at <= ?'; $bindings[] = $filters['to'] . ' 23:59:59'; }

        $total  = (int) $db->scalar("SELECT COUNT(*) FROM sms_outbox WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;
        $rows   = $db->select(
            "SELECT * FROM sms_outbox WHERE {$where} ORDER BY created_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        // Monthly cost summary
        $monthlyCost = $db->selectOne(
            "SELECT COALESCE(SUM(cost_minor),0) AS total_minor, COUNT(*) AS total_sms,
                    COALESCE(SUM(segment_count),0) AS total_segments
             FROM sms_outbox WHERE tenant_id = ? AND YEAR(created_at) = YEAR(CURDATE())
               AND MONTH(created_at) = MONTH(CURDATE()) AND status != 'opted_out'",
            [$tenantId]
        );

        // Opt-out count
        $optOutCount = (int) $db->scalar(
            "SELECT COUNT(DISTINCT msisdn) FROM sms_outbox WHERE tenant_id = ? AND status = 'opted_out'",
            [$tenantId]
        );

        $currency = $request->get('tenant')->currencyCode();

        return $this->layout($response, $request, 'admin/sms/index', [
            'title'       => 'SMS Outbox',
            'rows'        => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'last_page'   => (int) ceil($total / $perPage) ?: 1,
            'filters'     => $filters,
            'monthlyCost' => $monthlyCost,
            'optOutCount' => $optOutCount,
            'currency'    => $currency,
            'statuses'    => ['pending','sent','delivered','failed','opted_out'],
        ]);
    }

    public function deliveryReports(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.view');
        $tenantId = $request->get('tenant')->id();
        $outboxId = (int) $request->route('outbox_id');
        $db       = \App\Core\Database::getInstance();

        $reports = $db->select(
            "SELECT * FROM sms_delivery_reports WHERE tenant_id = ? AND outbox_id = ? ORDER BY received_at DESC",
            [$tenantId, $outboxId]
        );

        if ($request->expectsJson()) return $response->json($reports);

        return $response->json($reports); // Simple JSON for AJAX
    }

    public function optOuts(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.view');
        $tenantId = $request->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();

        $optOuts = $db->select(
            "SELECT DISTINCT msisdn, MAX(created_at) AS opted_out_at
             FROM sms_outbox WHERE tenant_id = ? AND status = 'opted_out'
             GROUP BY msisdn ORDER BY opted_out_at DESC",
            [$tenantId]
        );

        return $this->layout($response, $request, 'admin/sms/opt_outs', [
            'title'   => 'SMS Opt-Outs',
            'optOuts' => $optOuts,
        ]);
    }

    public function inbox(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.view');
        $tenantId = $request->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $page     = max(1, (int) $request->input('page', 1));
        $perPage  = 30;

        $total  = (int) $db->scalar("SELECT COUNT(*) FROM sms_inbox WHERE tenant_id = ?", [$tenantId]);
        $offset = ($page - 1) * $perPage;
        $rows   = $db->select(
            "SELECT * FROM sms_inbox WHERE tenant_id = ? ORDER BY received_at DESC LIMIT ? OFFSET ?",
            [$tenantId, $perPage, $offset]
        );

        return $this->layout($response, $request, 'admin/sms/inbox', [
            'title'     => 'SMS Inbox',
            'rows'      => $rows,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int) ceil($total / $perPage) ?: 1,
        ]);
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
