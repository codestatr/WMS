<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response};
use App\Services\ReportService;

/**
 * DashboardController — main KPI dashboard.
 *
 * Renders the admin home page with:
 *   - KPI cards: revenue this month, collections today, outstanding balance,
 *                active subscribers, open tickets, pending payouts
 *   - 30-day daily revenue sparkline (JSON data for JS chart)
 *   - 30-day daily collections sparkline
 *   - Recent activity feed (last 15 cross-entity events)
 *   - Expiry alerts (permits, compliance documents)
 *
 * Heavy queries are deferred to ReportService so they can be cached later.
 */
class DashboardController
{
    public function index(Request $request, Response $response): Response
    {
        $user = $request->get('user') ?? [];
        $role = $user['role_slug'] ?? '';
        $tenantId = (int) $request->get('tenant')->id();
        if ($role === 'customer') {
            return $response->redirect('/portal/login');
        }
        $linkedCollector = $role !== 'driver' && (bool) Database::getInstance()->scalar(
            "SELECT 1 FROM collectors
             WHERE user_id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1",
            [(int)($user['id'] ?? 0), $tenantId]
        );
        if ($role === 'community_collector' || $linkedCollector) {
            return $response->redirect('/collector/jobs');
        }
        if ($role === 'driver') {
            return $response->redirect('/driver/jobs');
        }
        if ($role === 'hr_officer') {
            return $response->redirect('/hr');
        }
        if ($role === 'receptionist') {
            return $response->redirect('/customers');
        }
        if ($role === 'dispatcher') {
            return $response->redirect('/routes');
        }
        if ($role === 'aggregation_clerk') {
            return $response->redirect('/aggregation');
        }
        if ($role === 'translator' || $role === 'language_reviewer') {
            return $response->redirect('/translations');
        }
        if ($role === 'county_officer' && $request->get('tenant')->get('type') === 'county') {
            return $response->redirect('/county/dashboard');
        }
        if ($role === 'iot_technician') {
            return $response->redirect('/iot/devices');
        }
        $gate = $request->get('gate');
        if ($gate && !$gate->allows('reports.view')) {
            foreach ([
                'hr.employees.view'=>'/hr','payroll.view'=>'/hr/payroll','customers.view'=>'/customers',
                'pickups.view'=>'/pickup-requests','tickets.view'=>'/tickets','invoices.view'=>'/invoices',
                'payments.view'=>'/payments','payouts.view'=>'/payouts','subscriptions.view'=>'/subscriptions',
                'routes.view'=>'/routes','schedules.view'=>'/schedules','drivers.view'=>'/drivers',
                'collectors.view'=>'/collectors','aggregation.view'=>'/aggregation','vehicles.view'=>'/vehicles',
                'bins.view'=>'/bins','waste.view'=>'/waste','compliance.view'=>'/compliance','epr.view'=>'/epr',
                'reports.view'=>'/reports','translations.view'=>'/translations','announcements.view'=>'/announcements/manage',
                'rewards.view'=>'/rewards','permits.view'=>'/permits','privacy.view'=>'/privacy/requests',
                'audit.view'=>'/audit-log','iot.view'=>'/iot/devices','county.view'=>'/county/dashboard',
            ] as $permission=>$path) {
                if ($gate->allows($permission)) return $response->redirect($path);
            }
        }
        $request->get('gate')?->authorize('reports.view');

        $db       = Database::getInstance();
        $svc      = new ReportService($db);
        $currency = $request->get('tenant')->currencyCode();

        // ── KPI cards ─────────────────────────────────────────────────────────

        // Revenue this month (paid payments)
        $revenueMonth = (int)$db->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM payments
             WHERE tenant_id=? AND status='completed'
               AND YEAR(received_at)=YEAR(CURDATE()) AND MONTH(received_at)=MONTH(CURDATE())",
            [$tenantId]
        );

        // Revenue last month for comparison
        $revenueLastMonth = (int)$db->scalar(
            "SELECT COALESCE(SUM(amount_minor),0) FROM payments
             WHERE tenant_id=? AND status='completed'
               AND YEAR(received_at)=YEAR(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))
               AND MONTH(received_at)=MONTH(DATE_SUB(CURDATE(),INTERVAL 1 MONTH))",
            [$tenantId]
        );

        // Outstanding balance (all unpaid invoices)
        $outstanding = (int)$db->scalar(
            "SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices
             WHERE tenant_id=? AND status IN ('sent','partially_paid','overdue') AND deleted_at IS NULL",
            [$tenantId]
        );

        // Overdue invoices
        $overdueCount = (int)$db->scalar(
            "SELECT COUNT(*) FROM invoices WHERE tenant_id=? AND status='overdue' AND deleted_at IS NULL",
            [$tenantId]
        );

        // Collections today
        $collectionsToday = (int)$db->scalar(
            "SELECT COUNT(*) FROM collection_tasks
             WHERE tenant_id=? AND DATE(collected_at)=CURDATE() AND status='completed'",
            [$tenantId]
        );

        // Collections scheduled today
        $scheduledToday = (int)$db->scalar(
            "SELECT COUNT(*) FROM schedules
             WHERE tenant_id=? AND scheduled_date=CURDATE() AND status='scheduled'",
            [$tenantId]
        );

        // Active subscriptions
        $activeSubs = (int)$db->scalar(
            "SELECT COUNT(*) FROM subscriptions WHERE tenant_id=? AND status='active'",
            [$tenantId]
        );

        // Open tickets
        $openTickets = (int)$db->scalar(
            "SELECT COUNT(*) FROM tickets WHERE tenant_id=? AND status NOT IN ('resolved','closed')",
            [$tenantId]
        );

        // Pending payouts
        $pendingPayouts = (int)$db->scalar(
            "SELECT COUNT(*) FROM payout_batches WHERE tenant_id=? AND status='pending_approval'",
            [$tenantId]
        );

        // Pending collectors (awaiting approval)
        $pendingCollectors = (int)$db->scalar(
            "SELECT COUNT(*) FROM collectors WHERE tenant_id=? AND status='pending' AND deleted_at IS NULL",
            [$tenantId]
        );

        // ── Trend sparklines (30 days) ────────────────────────────────────────

        $revenueTrend     = $svc->dailyRevenue($tenantId, 30);
        $collectionsTrend = $svc->dailyCollections($tenantId, 30);

        // ── Expiry alerts ─────────────────────────────────────────────────────

        $expiringPermits = $db->select(
                        "SELECT permit_type, permit_number, expires_at AS expiry_date FROM permits
             WHERE tenant_id=? AND status='active'
                             AND expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                         ORDER BY expires_at ASC LIMIT 5",
            [$tenantId]
        );

        $expiringCompliance = $db->select(
            "SELECT ct.name AS doc_name, ci.expiry_date
             FROM compliance_instances ci
             JOIN compliance_templates ct ON ct.id = ci.template_id
             WHERE ci.tenant_id=? AND ci.status='valid'
               AND ci.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
             ORDER BY ci.expiry_date ASC LIMIT 5",
            [$tenantId]
        );

        // ── Recent activity feed ──────────────────────────────────────────────

        $activity = $svc->recentActivity($tenantId, 15);

        // ── Top routes by completion rate (this month) ────────────────────────

        $topRoutes = $db->select(
            "SELECT r.name AS route_name,
                    COUNT(ct.id) AS total,
                    SUM(ct.status='completed') AS completed,
                    ROUND(100 * SUM(ct.status='completed') / NULLIF(COUNT(ct.id),0),1) AS rate
             FROM collection_tasks ct
             JOIN schedules s ON s.id = ct.schedule_id
             JOIN routes r ON r.id = s.route_id
             WHERE ct.tenant_id=?
               AND YEAR(ct.created_at)=YEAR(CURDATE())
               AND MONTH(ct.created_at)=MONTH(CURDATE())
             GROUP BY r.id, r.name
             ORDER BY rate DESC LIMIT 5",
            [$tenantId]
        );

        return $response->view('layouts/app', [
            'title'              => 'Dashboard',
            'locale'             => $request->get('locale', 'en'),
            'isRtl'              => $request->get('is_rtl', false),
            'tenant'             => $request->get('tenant'),
            'user'               => $request->get('user'),
            'gate'               => $request->get('gate'),
            // KPIs
            'revenueMonth'       => $revenueMonth,
            'revenueLastMonth'   => $revenueLastMonth,
            'outstanding'        => $outstanding,
            'overdueCount'       => $overdueCount,
            'collectionsToday'   => $collectionsToday,
            'scheduledToday'     => $scheduledToday,
            'activeSubs'         => $activeSubs,
            'openTickets'        => $openTickets,
            'pendingPayouts'     => $pendingPayouts,
            'pendingCollectors'  => $pendingCollectors,
            'currency'           => $currency,
            // Trends
            'revenueTrend'       => $revenueTrend,
            'collectionsTrend'   => $collectionsTrend,
            // Alerts
            'expiringPermits'    => $expiringPermits,
            'expiringCompliance' => $expiringCompliance,
            // Feed
            'activity'           => $activity,
            'topRoutes'          => $topRoutes,
            // View path for layouts/app to include
            'content'            => $this->renderView(
                base_path('app/Views/dashboard/index.php'),
                compact(
                    'revenueMonth','revenueLastMonth','outstanding','overdueCount',
                    'collectionsToday','scheduledToday','activeSubs','openTickets',
                    'pendingPayouts','pendingCollectors','currency',
                    'revenueTrend','collectionsTrend',
                    'expiringPermits','expiringCompliance','activity','topRoutes'
                ) + [
                    'gate' => $request->get('gate'),
                    'tenant' => $request->get('tenant'),
                    'user' => $user,
                ]
            ),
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
