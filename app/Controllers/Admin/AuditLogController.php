<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response};
use App\Services\ReportService;

/**
 * AuditLogController — paginated audit log viewer with CSV export.
 *
 * Permissions: audit.view
 */
class AuditLogController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('audit.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $page    = max(1, (int)$request->input('page', 1));
        $perPage = 40;
        $filters = $request->only(['user_id', 'action', 'from', 'to']);

        $where    = 'al.tenant_id = ?';
        $bindings = [$tenantId];

        if (!empty($filters['user_id'])) {
            $where    .= ' AND al.user_id = ?';
            $bindings[] = (int)$filters['user_id'];
        }
        if (!empty($filters['action'])) {
            $where    .= ' AND al.action LIKE ?';
            $bindings[] = '%' . $filters['action'] . '%';
        }
        if (!empty($filters['from'])) {
            $where    .= ' AND al.created_at >= ?';
            $bindings[] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $where    .= ' AND al.created_at <= ?';
            $bindings[] = $filters['to'] . ' 23:59:59';
        }

        $total  = (int)$db->scalar("SELECT COUNT(*) FROM audit_logs al WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $rows = $db->select(
            "SELECT al.*, u.name AS user_name, u.email AS user_email
             FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
             WHERE {$where}
             ORDER BY al.created_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        // CSV export
        if ($request->input('export') === 'csv') {
            $all = $db->select(
                "SELECT al.id, al.created_at, u.name AS user_name, al.action, al.ip_address, al.notes
                 FROM audit_logs al LEFT JOIN users u ON u.id=al.user_id
                 WHERE {$where} ORDER BY al.created_at DESC",
                $bindings
            );
            $csv = wms_branded_csv(ReportService::toCsv(
                ['ID','Timestamp','User','Action','IP','Notes'],
                $all
            ), 'Audit Log', $request->get('tenant'));
            return $response
                ->header('Content-Type', 'text/csv; charset=utf-8')
                ->header('Content-Disposition', 'attachment; filename="'.wms_branded_filename('audit-log-'.date('Y-m-d').'.csv', $request->get('tenant')).'"')
                ->binary($csv, 'text/csv; charset=utf-8');
        }

        // Distinct users for filter dropdown
        $users = $db->select(
            "SELECT DISTINCT u.id, u.name
             FROM audit_logs al JOIN users u ON u.id=al.user_id
             WHERE al.tenant_id=? ORDER BY u.name",
            [$tenantId]
        );

        // Distinct actions for filter dropdown
        $actions = $db->select(
            "SELECT DISTINCT action FROM audit_logs WHERE tenant_id=? ORDER BY action",
            [$tenantId]
        );

        return $response->view('layouts/app', [
            'title'    => 'Audit Log',
            'content'  => $this->renderView(base_path('app/Views/admin/audit_logs/index.php'), [
                'rows' => $rows,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int)ceil($total / $perPage)),
                'filters' => $filters,
                'users' => $users,
                'actions' => $actions,
            ]),
            'locale'   => $request->get('locale', 'en'),
            'isRtl'    => $request->get('is_rtl', false),
            'tenant'   => $request->get('tenant'),
            'user'     => $request->get('user'),
            'gate'     => $request->get('gate'),
        ]);
    }

    private function renderView(string $path, array $data): string
    {
        extract($data);
        ob_start();
        if (file_exists($path)) include $path;
        return ob_get_clean();
    }
}
