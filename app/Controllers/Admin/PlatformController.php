<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};

/**
 * PlatformController — super-admin / platform-owner dashboard.
 *
 * Only accessible to the special platform tenant (type = 'platform').
 * Provides a cross-tenant overview of all tenants, billing, and system health.
 *
 * Features:
 *   - All tenants: list, status, plan, revenue
 *   - Configurable monthly platform subscription invoices
 *   - Tenant impersonation (session-based, audit-logged)
 *   - System health: DB size, queue depths, error rates
 *   - Feature flag management across all tenants
 *
 * Permission: platform.admin (assigned only to platform tenant super-admin)
 *
 * [VERIFY] impersonation audit trail requirements with legal/compliance team.
 */
class PlatformController
{
    // ── Dashboard ─────────────────────────────────────────────────────────────

    public function dashboard(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $db = Database::getInstance();

        // Tenant counts by status
        $tenantStats = $db->selectOne(
            "SELECT
                COUNT(*) AS total,
                SUM(status='active')    AS active,
                SUM(status='trial')     AS trial,
                SUM(status='suspended') AS suspended,
                SUM(status='cancelled') AS cancelled,
                SUM(type='operator')    AS operators,
                SUM(type='county')      AS counties,
                SUM(type='platform')    AS platform_count
             FROM tenants WHERE deleted_at IS NULL",
            []
        ) ?? [];

        // Recent 10 tenants
        $recent = $db->select(
            "SELECT id,name,slug,type,status,plan,country,created_at
             FROM tenants WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT 10",
            []
        );

        // Queue depths
        $queueDepths = [
            'notifications' => (int)$db->scalar("SELECT COUNT(*) FROM notification_queue WHERE status='pending'"),
            'webhooks'      => (int)$db->scalar("SELECT COUNT(*) FROM webhook_deliveries WHERE status='pending'"),
            'tax_invoices'  => (int)$db->scalar("SELECT COUNT(*) FROM tax_invoice_queue WHERE status='pending'"),
            'iot_dead'      => (int)$db->scalar("SELECT COUNT(*) FROM iot_dead_letter"),
        ];

        // Audit log today
        $auditToday = (int)$db->scalar(
            "SELECT COUNT(*) FROM audit_logs WHERE DATE(created_at)=CURDATE()"
        );

        // Platform revenue summary
        $revenueSummary = $db->selectOne(
            "SELECT
                COALESCE(SUM(CASE WHEN status='completed' AND MONTH(received_at)=MONTH(CURDATE()) AND YEAR(received_at)=YEAR(CURDATE()) THEN amount_minor ELSE 0 END),0) AS revenue_month,
                COALESCE(SUM(CASE WHEN status='completed' THEN amount_minor ELSE 0 END),0) AS revenue_total
             FROM payments",
            []
        ) ?? ['revenue_month' => 0, 'revenue_total' => 0];

        // Revenue trend over recent months
        $revenueTrend = $db->select(
            "SELECT DATE_FORMAT(received_at, '%Y-%m') AS month,
                    COALESCE(SUM(amount_minor),0) AS total_minor
             FROM payments
             WHERE status='completed'
               AND received_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
             GROUP BY DATE_FORMAT(received_at, '%Y-%m')
             ORDER BY month ASC",
            []
        );

        // Global and tenant feature flag summary
        $featureFlagSummary = $db->selectOne(
            "SELECT
                COUNT(*) AS total,
                SUM(enabled=1) AS enabled,
                COUNT(DISTINCT flag) AS unique_flags
             FROM feature_flags",
            []
        ) ?? ['total' => 0, 'enabled' => 0, 'unique_flags' => 0];

        $content = $this->renderView(base_path('app/Views/admin/platform/dashboard.php'), [
            'tenantStats'       => $tenantStats,
            'recent'            => $recent,
            'queueDepths'       => $queueDepths,
            'auditToday'        => $auditToday,
            'revenueSummary'    => $revenueSummary,
            'revenueTrend'      => $revenueTrend,
            'featureFlagSummary'=> $featureFlagSummary,
        ]);

        return $this->view($response, $request, 'admin/platform/dashboard', [
            'title'            => 'Platform Admin',
            'content'          => $content,
            'tenantStats'      => $tenantStats,
            'recent'           => $recent,
            'queueDepths'      => $queueDepths,
            'auditToday'       => $auditToday,
            'revenueSummary'   => $revenueSummary,
            'revenueTrend'     => $revenueTrend,
            'featureFlagSummary' => $featureFlagSummary,
        ]);
    }

    // ── Tenant list ───────────────────────────────────────────────────────────

    public function tenants(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $db      = Database::getInstance();
        $page    = max(1,(int)$request->input('page',1));
        $perPage = 40;
        $search  = trim((string)$request->input('search',''));
        $status  = trim((string)$request->input('status',''));
        $type    = trim((string)$request->input('type',''));

        $where    = 'deleted_at IS NULL';
        $bindings = [];
        if ($search)  { $where .= ' AND (name LIKE ? OR slug LIKE ? OR domain LIKE ?)'; $s='%'.$search.'%'; $bindings=array_merge($bindings,[$s,$s,$s]); }
        if ($status)  { $where .= ' AND status=?'; $bindings[] = $status; }
        if ($type)    { $where .= ' AND type=?';   $bindings[] = $type; }

        $total  = (int)$db->scalar("SELECT COUNT(*) FROM tenants WHERE {$where}", $bindings);
        $offset = ($page-1)*$perPage;

        $rows = $db->select(
            "SELECT t.*,
                    (SELECT COUNT(*) FROM users u WHERE u.tenant_id=t.id) AS user_count,
                    (SELECT COUNT(*) FROM customers c WHERE c.tenant_id=t.id AND c.deleted_at IS NULL) AS customer_count
             FROM tenants t WHERE {$where} ORDER BY t.created_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage,$offset])
        );

        return $this->view($response, $request, 'admin/platform/tenants', [
            'title'     => 'All Tenants',
            'rows'      => $rows,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int)ceil($total/$perPage)?:1,
            'search'    => $search,
            'status'    => $status,
            'type'      => $type,
        ]);
    }

    // ── Tenant status change ──────────────────────────────────────────────────

    public function setTenantStatus(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $db     = Database::getInstance();
        $id     = (int)$request->route('id');
        $status = $request->input('status','active');
        $allowed = ['active','suspended','trial','cancelled'];
        if (!in_array($status, $allowed, true)) $status = 'suspended';

        // Prevent platform-owner from suspending itself
        if ($id === $request->get('tenant')->id()) {
            Session::flash('error', 'Cannot change status of the platform tenant itself.');
            return $response->redirect('/platform/tenants');
        }

        $db->statement("UPDATE tenants SET status=?, updated_at=NOW() WHERE id=?", [$status,$id]);

        $db->insert(
            "INSERT INTO audit_logs (tenant_id, user_id, ip_address, action, notes, created_at)
             VALUES (?,?,?,'platform_tenant_status_change',?,NOW())",
            [$request->get('tenant')->id(), Session::userId(), $request->ip(),
             json_encode(['target_tenant_id'=>$id,'new_status'=>$status])]
        );

        Session::flash('success', "Tenant #{$id} status set to {$status}.");
        return $response->redirect('/platform/tenants');
    }

    // ── Impersonate tenant ────────────────────────────────────────────────────

    public function impersonate(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $db           = Database::getInstance();
        $targetId     = (int)$request->route('id');
        $platformId   = $request->get('tenant')->id();

        if ($targetId === $platformId) {
            Session::flash('error', 'Cannot impersonate the platform tenant.');
            return $response->redirect('/platform/tenants');
        }

        $target = $db->selectOne("SELECT id,name,slug FROM tenants WHERE id=? AND deleted_at IS NULL LIMIT 1",[$targetId]);
        if (!$target) return $response->status(404)->view('errors/404');

        // Store original platform session so we can restore
        \App\Core\Session::set('platform_original_tenant_id', $platformId);
        \App\Core\Session::set('platform_impersonating', $targetId);
        \App\Core\Session::set('platform_impersonating_name', $target['name']);

        // Audit
        $db->insert(
            "INSERT INTO audit_logs (tenant_id, user_id, ip_address, action, notes, created_at)
             VALUES (?,?,?,'platform_impersonate_start',?,NOW())",
            [$platformId, Session::userId(), $request->ip(),
             json_encode(['target_tenant_id'=>$targetId,'target_name'=>$target['name']])]
        );

        Session::flash('warning', t('common.auto.impersonating_tenant', ['tenant' => e($target['name'])]) . '. <a href="/platform/impersonate/stop">' . e(t('common.auto.stop_impersonation')) . '</a>');
        return $response->redirect('/dashboard');
    }

    public function stopImpersonation(Request $request, Response $response): Response
    {
        $platformId = (int)\App\Core\Session::get('platform_original_tenant_id', 0);
        if (!$platformId) return $response->redirect('/dashboard');

        $db = Database::getInstance();
        $db->insert(
            "INSERT INTO audit_logs (tenant_id, user_id, ip_address, action, notes, created_at)
             VALUES (?,?,?,'platform_impersonate_stop',?,NOW())",
            [$platformId, Session::userId(), $request->ip(),
             json_encode(['impersonated_tenant_id' => \App\Core\Session::get('platform_impersonating')])]
        );

        \App\Core\Session::remove('platform_impersonating');
        \App\Core\Session::remove('platform_impersonating_name');
        \App\Core\Session::remove('platform_original_tenant_id');

        Session::flash('success', 'Impersonation ended. Back to platform context.');
        return $response->redirect('/platform/dashboard');
    }

    // ── Feature flags (cross-tenant) ──────────────────────────────────────────

    public function featureFlags(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $db = Database::getInstance();

        $flags = $db->select(
            "SELECT ff.*, t.name AS tenant_name
             FROM feature_flags ff LEFT JOIN tenants t ON t.id=ff.tenant_id
             ORDER BY ff.flag ASC, ff.tenant_id ASC",
            []
        );

        $globalFlags = $db->select(
            "SELECT DISTINCT flag FROM feature_flags WHERE tenant_id IS NULL ORDER BY flag", []
        );

        return $this->view($response, $request, 'admin/platform/feature_flags', [
            'title'       => 'Feature Flags',
            'flags'       => $flags,
            'globalFlags' => $globalFlags,
        ]);
    }

    public function setGlobalFlag(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $db      = Database::getInstance();
        $flag    = preg_replace('/[^a-z0-9_]/', '', (string)$request->input('flag',''));
        $enabled = $request->bool('enabled', false) ? 1 : 0;

        if (!$flag) {
            Session::flash('error','Invalid flag name.'); return $response->redirect('/platform/feature-flags');
        }

        $db->statement(
            "INSERT INTO feature_flags (tenant_id, flag, enabled, updated_at)
             VALUES (NULL,?,?,NOW()) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled), updated_at=NOW()",
            [$flag, $enabled]
        );

        Session::flash('success', "Global flag '{$flag}' ".($enabled?'enabled':'disabled').'.');
        return $response->redirect('/platform/feature-flags');
    }

    // ── System health ─────────────────────────────────────────────────────────

    public function health(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $db = Database::getInstance();

        // Table row counts
        $tables = ['tenants','users','customers','invoices','payments','collection_tasks',
                   'waste_records','sms_outbox','notification_queue','audit_logs','iot_telemetry'];
        $counts = [];
        foreach ($tables as $t) {
            $counts[$t] = (int)$db->scalar("SELECT COUNT(*) FROM `{$t}`");
        }

        // PHP info
        $phpInfo = [
            'version'   => PHP_VERSION,
            'intl'      => extension_loaded('intl'),
            'sodium'    => extension_loaded('sodium'),
            'gd'        => extension_loaded('gd'),
            'mbstring'  => extension_loaded('mbstring'),
            'openssl'   => extension_loaded('openssl'),
        ];

        return $this->view($response, $request, 'admin/platform/health', [
            'title'   => 'System Health',
            'counts'  => $counts,
            'phpInfo' => $phpInfo,
        ]);
    }

    public function billing(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $db = Database::getInstance();
        $subs = $db->select("SELECT ps.*,t.name AS tenant_name,t.slug FROM platform_subscriptions ps JOIN tenants t ON t.id=ps.tenant_id WHERE t.type<>'platform' ORDER BY t.name");
        foreach ($subs as $sub) {
            $next = $sub['next_invoice_date'];
            while ($sub['is_active'] && (int)$sub['amount_minor'] > 0 && $next <= date('Y-m-d')) {
                $periodStart = $next;
                $periodEnd = date('Y-m-t', strtotime($periodStart));
                $db->statement(
                    "INSERT IGNORE INTO platform_invoices (tenant_id,period_start,period_end,due_date,amount_minor,currency_code,status,created_at) VALUES (?,?,?,?,?,?,'unpaid',NOW())",
                    [$sub['tenant_id'],$periodStart,$periodEnd,$periodStart,$sub['amount_minor'],$sub['currency_code']]
                );
                $next = date('Y-m-01', strtotime($periodStart . ' first day of next month'));
            }
            if ($next !== $sub['next_invoice_date']) {
                $db->statement('UPDATE platform_subscriptions SET next_invoice_date=?,updated_at=NOW() WHERE id=?',[$next,$sub['id']]);
            }
        }
        $invoices = $db->select("SELECT pi.*,t.name AS tenant_name FROM platform_invoices pi JOIN tenants t ON t.id=pi.tenant_id ORDER BY pi.status='unpaid' DESC,pi.due_date DESC LIMIT 500");
        return $this->view($response,$request,'admin/platform/billing',[
            'title'=>'Platform Billing',
            'tenants'=>$db->select("SELECT id,name,currency_code FROM tenants WHERE type<>'platform' ORDER BY name"),
            'subscriptions'=>$db->select("SELECT ps.*,t.name AS tenant_name FROM platform_subscriptions ps JOIN tenants t ON t.id=ps.tenant_id ORDER BY t.name"),
            'invoices'=>$invoices,
        ]);
    }

    public function saveSubscription(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $tenantId=(int)$request->input('tenant_id',0);
        $amount=(int)$request->input('amount_minor',0);
        $active=$request->bool('is_active',false)?1:0;
        $db=Database::getInstance();
        $tenant=$db->selectOne("SELECT id,currency_code FROM tenants WHERE id=? AND type<>'platform' LIMIT 1",[$tenantId]);
        if (!$tenant || $amount<0) {
            Session::flash('error','Choose a valid tenant and non-negative monthly amount.');
            return $response->redirect('/platform/billing');
        }
        $next=date('Y-m-01',strtotime('first day of next month'));
        $db->statement("INSERT INTO platform_subscriptions (tenant_id,amount_minor,currency_code,next_invoice_date,is_active) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE amount_minor=VALUES(amount_minor),currency_code=VALUES(currency_code),is_active=VALUES(is_active),updated_at=NOW()",[$tenantId,$amount,$tenant['currency_code']?:'KES',$next,$active]);
        Session::flash('success','Platform subscription price saved. Changes apply to future invoices.');
        return $response->redirect('/platform/billing');
    }

    public function markPlatformInvoicePaid(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('platform.admin');
        $reference=trim((string)$request->input('payment_reference',''));
        if ($reference==='') {
            Session::flash('error','Enter the payment reference before marking this invoice paid.');
            return $response->redirect('/platform/billing');
        }
        $changed=Database::getInstance()->statement("UPDATE platform_invoices SET status='paid',payment_reference=?,paid_at=NOW() WHERE id=? AND status='unpaid'",[mb_substr($reference,0,150),(int)$request->route('id')]);
        if (!$changed) {
            Session::flash('error','Invoice not found or already settled.');
            return $response->redirect('/platform/billing');
        }
        Session::flash('success','Platform invoice marked paid.');
        return $response->redirect('/platform/billing');
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        return $res->view('layouts/app', array_merge($data, [
            'locale' => $req->get('locale','en'),
            'isRtl'  => $req->get('is_rtl',false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
    }

    private function renderView(string $path, array $data): string
    {
        extract($data);
        ob_start();
        if (file_exists($path)) {
            include $path;
        }
        return (string) ob_get_clean();
    }
}
