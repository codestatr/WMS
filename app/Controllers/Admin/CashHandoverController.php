<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};

/**
 * CashHandoverController — end-of-day cash submission and supervisor confirmation.
 *
 * Flow:
 *   Driver submits → status 'submitted'
 *   Supervisor confirms → status 'confirmed' (amount verified)
 *   Supervisor rejects → status 'rejected' (driver must resubmit)
 *
 * Table: cash_handovers
 * Permissions:
 *   index / show  → cash.view
 *   store         → (any authenticated driver / self)
 *   confirm       → cash.confirm
 *   reject        → cash.confirm
 */
class CashHandoverController
{
    // ── Index (supervisor view) ───────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('cash.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $page    = max(1, (int) $request->input('page', 1));
        $perPage = 30;
        $filters = $request->only(['status', 'date', 'driver_id']);

        $where    = 'ch.tenant_id = ?';
        $bindings = [$tenantId];

        if (!empty($filters['status'])) {
            $where .= $filters['status'] === 'confirmed'
                ? ' AND ch.signed_at IS NOT NULL'
                : ' AND ch.signed_at IS NULL';
        }
        if (!empty($filters['date'])) {
            $where    .= ' AND ch.handover_date = ?';
            $bindings[] = $filters['date'];
        }
        if (!empty($filters['driver_id'])) {
            $where    .= ' AND ch.driver_id = ?';
            $bindings[] = (int) $filters['driver_id'];
        }

        $total  = (int) $db->scalar("SELECT COUNT(*) FROM cash_handovers ch WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $rows = $db->select(
                    "SELECT ch.*,
                        CASE WHEN ch.signed_at IS NULL THEN 'submitted' ELSE 'confirmed' END AS status,
                        ch.expected_minor AS amount_submitted_minor,
                        ch.actual_minor AS amount_confirmed_minor,
                    du.name AS driver_name,
                    u.name  AS confirmed_by_name
             FROM cash_handovers ch
             LEFT JOIN drivers d ON d.id = ch.driver_id
                 LEFT JOIN users du ON du.id = d.user_id
             LEFT JOIN users   u ON u.id = ch.received_by
             WHERE {$where}
             ORDER BY ch.handover_date DESC, ch.created_at DESC
             LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        // Totals
        $totals = $db->selectOne(
            "SELECT
                COALESCE(SUM(CASE WHEN ch.signed_at IS NOT NULL THEN ch.actual_minor ELSE 0 END),0) AS confirmed_total,
                COALESCE(SUM(CASE WHEN ch.signed_at IS NULL THEN ch.expected_minor ELSE 0 END),0) AS pending_total
             FROM cash_handovers ch WHERE ch.tenant_id=?",
            [$tenantId]
        );

        $drivers  = $db->select(
            "SELECT d.id, u.name FROM drivers d JOIN users u ON u.id=d.user_id
             WHERE d.tenant_id=? AND d.status='active' ORDER BY u.name", [$tenantId]
        );
        $currency = $request->get('tenant')->currencyCode();

        return $this->view($response, $request, 'admin/cash_handovers/index', [
            'title'    => 'Cash Handovers',
            'rows'     => $rows,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
            'last_page'=> (int) ceil($total / $perPage) ?: 1,
            'filters'  => $filters,
            'totals'   => $totals,
            'drivers'  => $drivers,
            'currency' => $currency,
            'statuses' => ['submitted','confirmed','rejected'],
        ]);
    }

    // ── Show ──────────────────────────────────────────────────────────────────

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('cash.view');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $db       = Database::getInstance();

        $handover = $db->selectOne(
                "SELECT ch.*, du.name AS driver_name, d.phone AS driver_phone,
                    u.name AS confirmed_by_name
             FROM cash_handovers ch
             LEFT JOIN drivers d ON d.id = ch.driver_id
                 LEFT JOIN users du ON du.id = d.user_id
             LEFT JOIN users   u ON u.id = ch.received_by
             WHERE ch.id=? AND ch.tenant_id=? LIMIT 1",
            [$id, $tenantId]
        );

        if (!$handover) return $response->status(404)->view('errors/404');

        return $this->view($response, $request, 'admin/cash_handovers/show', [
            'title'    => 'Cash Handover #' . $id,
            'handover' => $handover,
            'currency' => $request->get('tenant')->currencyCode(),
        ]);
    }

    // ── Driver submits end-of-day cash ────────────────────────────────────────

    public function store(Request $request, Response $response): Response
    {
        $tenantId = $request->get('tenant')->id();
        $userId   = Session::userId();
        $db       = Database::getInstance();

        $driver = $db->selectOne(
            "SELECT id FROM drivers WHERE user_id=? AND tenant_id=? AND status='active' LIMIT 1",
            [$userId, $tenantId]
        );
        if (!$driver) {
            Session::flash('error', 'Driver record not found.');
            return $response->redirect('/driver/summary');
        }

        $date         = trim((string) $request->input('handover_date', date('Y-m-d')));
        $amountSubmit = (int) round((float) $request->input('amount_submitted', 0) * 100);
        $notes        = mb_substr(trim((string) $request->input('notes', '')), 0, 1000);
        $odometer     = $request->input('odometer_end') ? (int) $request->input('odometer_end') : null;

        if ($amountSubmit < 0) {
            Session::flash('error', 'Invalid amount.');
            return $response->redirect('/driver/end-of-day');
        }

        // Idempotent: one handover per driver per date
        $existing = $db->selectOne(
            "SELECT id FROM cash_handovers WHERE driver_id=? AND tenant_id=? AND handover_date=? LIMIT 1",
            [$driver['id'], $tenantId, $date]
        );
        if ($existing) {
            Session::flash('warning', 'Handover already submitted for this date.');
            return $response->redirect('/driver/summary?date=' . urlencode($date));
        }

        $currency = $request->get('tenant')->currencyCode();

        $db->insert(
            "INSERT INTO cash_handovers
                (tenant_id, driver_id, handover_date, amount_submitted_minor,
                 currency_code, odometer_end, notes, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,'submitted',NOW(),NOW())",
            [$tenantId, $driver['id'], $date, $amountSubmit, $currency, $odometer, $notes]
        );

        // Audit log
        $db->insert(
            "INSERT INTO audit_logs (tenant_id, user_id, ip_address, action, notes, created_at)
             VALUES (?,?,?,'cash_handover_submitted',?,NOW())",
            [$tenantId, $userId, $request->ip(), json_encode(['date'=>$date,'amount_minor'=>$amountSubmit])]
        );

        Session::flash('success', 'Cash handover submitted successfully.');
        return $response->redirect('/driver/summary?date=' . urlencode($date));
    }

    // ── Supervisor confirms ───────────────────────────────────────────────────

    public function confirm(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('cash.confirm');
        $tenantId         = $request->get('tenant')->id();
        $id               = (int) $request->route('id');
        $userId           = Session::userId();
        $amountConfirmed  = (int) round((float) $request->input('amount_confirmed', 0) * 100);
        $notes            = mb_substr(trim((string) $request->input('confirm_notes', '')), 0, 500);
        $db               = Database::getInstance();

        $handover = $db->selectOne(
            "SELECT * FROM cash_handovers WHERE id=? AND tenant_id=? AND status='submitted' LIMIT 1",
            [$id, $tenantId]
        );

        if (!$handover) {
            Session::flash('error', 'Handover not found or already processed.');
            return $response->redirect('/cash-handovers');
        }

        $db->statement(
            "UPDATE cash_handovers
             SET status='confirmed', amount_confirmed_minor=?, confirmed_by=?,
                 confirmed_at=NOW(), confirm_notes=?, updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$amountConfirmed, $userId, $notes, $id, $tenantId]
        );

        // Record variance in audit log
        $variance = $amountConfirmed - (int)$handover['amount_submitted_minor'];
        $db->insert(
            "INSERT INTO audit_logs (tenant_id, user_id, ip_address, action, notes, created_at)
             VALUES (?,?,?,'cash_handover_confirmed',?,NOW())",
            [$tenantId, $userId, $request->ip(),
             json_encode(['handover_id'=>$id,'variance_minor'=>$variance])]
        );

        Session::flash('success', 'Handover confirmed.' . ($variance !== 0
            ? ' Variance: ' . number_format(abs($variance)/100, 2) . ($variance < 0 ? ' (shortage)' : ' (surplus)')
            : ''));
        return $response->redirect("/cash-handovers/{$id}");
    }

    public function reject(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('cash.confirm');
        $tenantId = $request->get('tenant')->id();
        $id       = (int) $request->route('id');
        $reason   = mb_substr(trim((string) $request->input('reason', '')), 0, 500);
        $db       = Database::getInstance();

        $db->statement(
            "UPDATE cash_handovers
             SET status='rejected', confirm_notes=?, confirmed_by=?, confirmed_at=NOW(), updated_at=NOW()
             WHERE id=? AND tenant_id=? AND status='submitted'",
            [$reason, Session::userId(), $id, $tenantId]
        );

        Session::flash('warning', 'Handover rejected. Driver must resubmit.');
        return $response->redirect("/cash-handovers/{$id}");
    }

    // ── Reconciliation summary ────────────────────────────────────────────────

    public function reconciliation(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('cash.view');
        $tenantId = $request->get('tenant')->id();
        $month    = $request->input('month', date('Y-m'));
        $db       = Database::getInstance();

        [$year, $mon] = explode('-', $month) + [0, 0];

        $rows = $db->select(
            "SELECT d.name AS driver_name,
                    SUM(ch.amount_submitted_minor)  AS submitted_total,
                    SUM(ch.amount_confirmed_minor)  AS confirmed_total,
                    SUM(ch.amount_confirmed_minor - ch.amount_submitted_minor) AS variance,
                    COUNT(*) AS handover_count,
                    SUM(ch.status='rejected') AS rejected_count
             FROM cash_handovers ch
             JOIN drivers d ON d.id = ch.driver_id
             WHERE ch.tenant_id=?
               AND YEAR(ch.handover_date)=? AND MONTH(ch.handover_date)=?
               AND ch.status = 'confirmed'
             GROUP BY d.id, d.name
             ORDER BY d.name",
            [$tenantId, (int)$year, (int)$mon]
        );

        return $this->view($response, $request, 'admin/cash_handovers/reconciliation', [
            'title'    => 'Cash Reconciliation — ' . $month,
            'rows'     => $rows,
            'month'    => $month,
            'currency' => $request->get('tenant')->currencyCode(),
        ]);
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        return $res->view('layouts/app', array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
    }
}
