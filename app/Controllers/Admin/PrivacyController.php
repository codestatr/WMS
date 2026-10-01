<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};

/**
 * PrivacyController — GDPR/data-protection tooling.
 *
 * Implements:
 *   - Data export (right of access): JSON download of a customer's personal data
 *   - Erasure request (right to be forgotten): anonymise PII fields
 *   - Consent log viewer
 *   - Data request queue (data_requests table)
 *
 * [VERIFY] local data protection laws (Kenya Data Protection Act 2019, etc.)
 * before using erasure — this is irreversible.
 *
 * Permissions:
 *   privacy.view   → read consent log and data request list
 *   privacy.manage → export and process erasure requests
 */
class PrivacyController
{
    // ── Index ─────────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('privacy.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $page     = max(1, (int)$request->input('page', 1));
        $perPage  = 20;

        $total  = (int)$db->scalar("SELECT COUNT(*) FROM data_requests WHERE tenant_id=?", [$tenantId]);
        $offset = ($page - 1) * $perPage;

        $requests = $db->select(
            "SELECT dr.*, c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email
             FROM data_requests dr
             LEFT JOIN customers c ON c.id = dr.customer_id
             WHERE dr.tenant_id=?
             ORDER BY dr.created_at DESC LIMIT ? OFFSET ?",
            [$tenantId, $perPage, $offset]
        );

        // Consent log (latest 30)
        $consents = $db->select(
            "SELECT co.*, c.name AS customer_name
             FROM consents co LEFT JOIN customers c ON c.id=co.customer_id
             WHERE co.tenant_id=? ORDER BY co.created_at DESC LIMIT 30",
            [$tenantId]
        );

        return $this->view($response, $request, 'admin/privacy/index', [
            'title'    => 'Privacy & Data',
            'requests' => $requests,
            'consents' => $consents,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
            'last_page'=> (int)ceil($total / $perPage) ?: 1,
        ]);
    }

    // ── Submit data request (customer-initiated or admin-initiated) ───────────

    public function submitRequest(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('privacy.manage');
        $tenantId   = $request->get('tenant')->id();
        $customerId = (int)$request->input('customer_id', 0);
        $type       = $request->input('type', 'export'); // export | erasure
        $db         = Database::getInstance();

        if (!$customerId || !in_array($type, ['export', 'erasure'], true)) {
            Session::flash('error', 'Customer ID and request type (export/erasure) required.');
            return $response->redirect('/privacy');
        }

        $customer = $db->selectOne(
            "SELECT id FROM customers WHERE id=? AND tenant_id=? LIMIT 1",
            [$customerId, $tenantId]
        );
        if (!$customer) {
            Session::flash('error', 'Customer not found.');
            return $response->redirect('/privacy');
        }

        $db->insert(
            "INSERT INTO data_requests
                (tenant_id, customer_id, type, status, requested_at, created_at)
             VALUES (?,?,?,'received',NOW(),NOW())",
            [$tenantId, $customerId, $type]
        );

        Session::flash('success', ucfirst($type) . ' request logged for customer #' . $customerId . '.');
        return $response->redirect('/privacy');
    }

    // ── Export (data download) ────────────────────────────────────────────────

    public function export(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('privacy.manage');
        $tenantId   = $request->get('tenant')->id();
        $customerId = (int)$request->route('customer_id');
        $db         = Database::getInstance();

        $customer = $db->selectOne(
            "SELECT id, uuid, name, email, phone, alt_phone, type, language, status,
                    registered_via, source, created_at
             FROM customers WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1",
            [$customerId, $tenantId]
        );
        if (!$customer) return $response->status(404)->json(['error' => 'customer_not_found']);

        $invoices = $db->select(
            "SELECT invoice_number, status, total_minor, paid_minor, currency_code, issued_at, due_date
             FROM invoices WHERE customer_id=? AND tenant_id=? AND deleted_at IS NULL
             ORDER BY issued_at DESC",
            [$customerId, $tenantId]
        );

        $payments = $db->select(
            "SELECT amount_minor, currency_code, method, provider_ref, received_at
             FROM payments WHERE customer_id=? AND tenant_id=? AND status='completed'
             ORDER BY received_at DESC",
            [$customerId, $tenantId]
        );

        $subscriptions = $db->select(
            "SELECT sp.name AS plan, s.status, s.start_date, s.end_date
             FROM subscriptions s JOIN service_plans sp ON sp.id=s.plan_id
             WHERE s.customer_id=? AND s.tenant_id=? AND s.deleted_at IS NULL",
            [$customerId, $tenantId]
        );

        $tickets = $db->select(
            "SELECT reference, subject, status, created_at
             FROM tickets WHERE customer_id=? AND tenant_id=?
             ORDER BY created_at DESC",
            [$customerId, $tenantId]
        );

        $consents = $db->select(
            "SELECT purpose, granted, locale, version, channel, created_at
             FROM consents WHERE customer_id=? AND tenant_id=?",
            [$customerId, $tenantId]
        );

        $data = [
            'export_date'   => date('c'),
            'data_controller' => $db->scalar("SELECT name FROM tenants WHERE id=? LIMIT 1", [$tenantId]),
            'customer'      => $customer,
            'invoices'      => $invoices,
            'payments'      => $payments,
            'subscriptions' => $subscriptions,
            'tickets'       => $tickets,
            'consents'      => $consents,
        ];

        $json     = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $filename = 'data-export-' . $customer['uuid'] . '-' . date('Y-m-d') . '.json';

        // Mark request fulfilled
        $db->statement(
            "UPDATE data_requests
             SET status='completed', completed_at=NOW()
             WHERE customer_id=? AND tenant_id=? AND type='export' AND status IN ('received','in_progress')
             ORDER BY created_at DESC LIMIT 1",
            [$customerId, $tenantId]
        );

        // Audit log
        $db->insert(
            "INSERT INTO audit_logs (tenant_id, user_id, ip_address, action, notes, created_at)
             VALUES (?,?,?,'data_export',?,NOW())",
            [$tenantId, Session::userId(), $request->ip(), json_encode(['customer_id' => $customerId])]
        );

        return $response
            ->header('Content-Type', 'application/json; charset=utf-8')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"")
            ->binary($json, 'application/json; charset=utf-8');
    }

    // ── Erasure (right to be forgotten) ──────────────────────────────────────

    public function erase(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('privacy.manage');
        $tenantId   = $request->get('tenant')->id();
        $customerId = (int)$request->route('customer_id');
        $db         = Database::getInstance();
        $userId     = Session::userId();

        $customer = $db->selectOne(
            "SELECT id, uuid FROM customers WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1",
            [$customerId, $tenantId]
        );
        if (!$customer) return $response->status(404)->json(['error' => 'not_found']);

        // Check no outstanding balance
        $outstanding = (int)$db->scalar(
            "SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices
             WHERE customer_id=? AND tenant_id=? AND status IN ('sent','overdue','partially_paid') AND deleted_at IS NULL",
            [$customerId, $tenantId]
        );
        if ($outstanding > 0) {
            Session::flash('error', 'Cannot erase: customer has an outstanding balance. Resolve invoices first.');
            return $response->redirect('/privacy');
        }

        // Anonymise PII — replace with hashed UUID reference
        $anon = 'ERASED-' . substr($customer['uuid'], 0, 8);

        $db->statement(
            "UPDATE customers
             SET name=?, email=NULL, phone=?, alt_phone=NULL, national_id=NULL,
                 notes=NULL, status='closed', deleted_at=NOW(), updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$anon, $anon, $customerId, $tenantId]
        );

        // Anonymise tickets
        $db->statement(
            "UPDATE tickets SET subject=CONCAT('ERASED-',id) WHERE customer_id=? AND tenant_id=?",
            [$customerId, $tenantId]
        );

        // Mark data request completed
        $db->statement(
            "UPDATE data_requests
             SET status='completed', completed_at=NOW()
             WHERE customer_id=? AND tenant_id=? AND type='erasure' AND status IN ('received','in_progress')
             ORDER BY created_at DESC LIMIT 1",
            [$customerId, $tenantId]
        );

        // Audit log (irreversible — always record this)
        $db->insert(
            "INSERT INTO audit_logs (tenant_id, user_id, ip_address, action, notes, created_at)
             VALUES (?,?,?,'data_erasure',?,NOW())",
            [$tenantId, $userId, $request->ip(),
             json_encode(['customer_id'=>$customerId,'uuid'=>$customer['uuid']])]
        );

        Session::flash('success', 'Customer data erased. PII anonymised. This cannot be undone.');
        return $response->redirect('/privacy');
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        $path = base_path('app/Views/' . $view . '.php');
        $viewData = array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl' => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user' => $req->get('user'),
            'gate' => $req->get('gate'),
        ]);
        ob_start();
        extract($viewData, EXTR_SKIP);
        if (is_file($path)) {
            include $path;
        }
        $content = ob_get_clean();

        return $res->view('layouts/app', array_merge($viewData, ['content' => $content]));
    }
}
