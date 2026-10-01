<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};

/**
 * PermitController — operator permits and compliance certificates.
 *
 * Covers: business licences, NEMA permits, county operating licences,
 * vehicle roadworthiness certificates, driver medical certs, etc.
 *
 * Schema: permits table (see schema.sql Section 13)
 * Permissions:
 *   permits.view   → read only
 *   permits.manage → create / edit / renew / delete
 */
class PermitController
{
    // ── Index ─────────────────────────────────────────────────────────────────

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('permits.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $page    = max(1, (int)$request->input('page', 1));
        $perPage = 30;
        $filters = $request->only(['status', 'type', 'expiry_window']);

        $validStatuses = ['active', 'expired', 'revoked', 'suspended'];
        if (!empty($filters['status']) && !in_array((string)$filters['status'], $validStatuses, true)) {
            $filters['status'] = '';
        }
        if (!empty($filters['type']) && !is_string($filters['type'])) {
            $filters['type'] = (string)$filters['type'];
        }

        $where    = 'tenant_id = ?';
        $bindings = [$tenantId];

        if (!empty($filters['status'])) {
            $where    .= ' AND status = ?';
            $bindings[] = $filters['status'];
        }
        if (!empty($filters['type'])) {
            $where    .= ' AND permit_type = ?';
            $bindings[] = $filters['type'];
        }
        // Expiry window: 'expired' | '30days' | '60days' | '90days'
        match ($filters['expiry_window'] ?? '') {
            'expired' => [$where .= ' AND expires_at < CURDATE()', null],
            '30days'  => [$where .= ' AND expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)', null],
            '60days'  => [$where .= ' AND expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 60 DAY)', null],
            '90days'  => [$where .= ' AND expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 90 DAY)', null],
            default   => null,
        };

        $total  = (int)$db->scalar("SELECT COUNT(*) FROM permits WHERE {$where}", $bindings);
        $offset = ($page - 1) * $perPage;

        $rows = $db->select(
            "SELECT id, tenant_id, operator_tenant_id, permit_type, permit_number,
                    issued_at AS issued_date, expires_at AS expiry_date,
                    status, NULL AS issuing_authority, NULL AS holder_name,
                    NULL AS holder_type, NULL AS holder_id, 30 AS reminder_days,
                    notes, created_at, updated_at
             FROM permits WHERE {$where} ORDER BY expires_at ASC, permit_type ASC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, $offset])
        );

        // Counts for alert strip
        $alertCounts = $db->selectOne(
            "SELECT
                SUM(expires_at < CURDATE()) AS expired_count,
                SUM(expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS expiring_30
             FROM permits WHERE tenant_id=? AND status='active'",
            [$tenantId]
        );

        $types = $db->select(
            "SELECT DISTINCT permit_type FROM permits WHERE tenant_id=? ORDER BY permit_type", [$tenantId]
        );

        return $this->view($response, $request, 'admin/permits/index', [
            'title'        => 'Permits & Licences',
            'rows'         => $rows,
            'total'        => $total,
            'page'         => $page,
            'per_page'     => $perPage,
            'last_page'    => (int)ceil($total / $perPage) ?: 1,
            'filters'      => $filters,
            'alertCounts'  => $alertCounts,
            'permitTypes'  => array_column($types, 'permit_type'),
            'statuses'     => ['active', 'expired', 'revoked', 'suspended'],
        ]);
    }

    // ── Create / Store ────────────────────────────────────────────────────────

    public function create(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('permits.manage');
        return $this->view($response, $request, 'admin/permits/form', [
            'title'  => 'Add Permit',
            'permit' => null,
            'errors' => [],
            'old'    => [],
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('permits.manage');
        $tenantId = $request->get('tenant')->id();

        $data   = $this->extractData($request);
        $errors = $this->validate($data);

        if ($errors) {
            return $this->view($response, $request, 'admin/permits/form', [
                'title' => 'Add Permit', 'permit' => null, 'errors' => $errors, 'old' => $data,
            ]);
        }

        $id = Database::getInstance()->insert(
            "INSERT INTO permits
                (tenant_id, operator_tenant_id, permit_type, permit_number, issued_at, expires_at,
                 status, conditions, notes, created_at, updated_at)
             VALUES (?,?,?,?,?,?, 'active', ?, ?, NOW(), NOW())",
            [
                $tenantId,
                $tenantId,
                $data['permit_type'],
                $data['permit_number'],
                $data['issued_date'] ?: null,
                $data['expiry_date'],
                null,
                $data['notes'],
            ]
        );

        Session::flash('success', 'Permit added. Set a reminder to renew before expiry.');
        return $response->redirect("/permits/{$id}");
    }

    // ── Show ──────────────────────────────────────────────────────────────────

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('permits.view');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $permit   = Database::getInstance()->selectOne(
            "SELECT id, tenant_id, operator_tenant_id, permit_type, permit_number,
                    issued_at AS issued_date, expires_at AS expiry_date,
                    status, NULL AS issuing_authority, NULL AS holder_name,
                    NULL AS holder_type, NULL AS holder_id, 30 AS reminder_days,
                    conditions, notes, created_at, updated_at
             FROM permits WHERE id=? AND tenant_id=? LIMIT 1", [$id, $tenantId]
        );

        if (!$permit) return $response->status(404)->view('errors/404');

        return $this->view($response, $request, 'admin/permits/show', [
            'title'  => $permit['permit_type'] . ' — ' . $permit['permit_number'],
            'permit' => $permit,
        ]);
    }

    // ── Edit / Update ─────────────────────────────────────────────────────────

    public function edit(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('permits.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $permit   = Database::getInstance()->selectOne(
            "SELECT id, tenant_id, operator_tenant_id, permit_type, permit_number,
                    issued_at AS issued_date, expires_at AS expiry_date,
                    status, NULL AS issuing_authority, NULL AS holder_name,
                    NULL AS holder_type, NULL AS holder_id, 30 AS reminder_days,
                    conditions, notes, created_at, updated_at
             FROM permits WHERE id=? AND tenant_id=? LIMIT 1", [$id, $tenantId]
        );

        if (!$permit) return $response->status(404)->view('errors/404');

        return $this->view($response, $request, 'admin/permits/form', [
            'title'  => 'Edit Permit',
            'permit' => $permit,
            'errors' => [],
            'old'    => $permit,
        ]);
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('permits.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $db       = Database::getInstance();

        $permit = $db->selectOne("SELECT id FROM permits WHERE id=? AND tenant_id=? LIMIT 1", [$id, $tenantId]);
        if (!$permit) return $response->status(404)->view('errors/404');

        $data   = $this->extractData($request);
        $errors = $this->validate($data);

        if ($errors) {
            $full = $db->selectOne(
                "SELECT id, tenant_id, operator_tenant_id, permit_type, permit_number,
                        issued_at AS issued_date, expires_at AS expiry_date,
                        status, NULL AS issuing_authority, NULL AS holder_name,
                        NULL AS holder_type, NULL AS holder_id, 30 AS reminder_days,
                        conditions, notes, created_at, updated_at
                 FROM permits WHERE id=? LIMIT 1", [$id]
            );
            return $this->view($response, $request, 'admin/permits/form', [
                'title' => 'Edit Permit', 'permit' => $full, 'errors' => $errors, 'old' => $data,
            ]);
        }

        $db->statement(
            "UPDATE permits
             SET permit_type=?, permit_number=?, issued_at=?, expires_at=?,
                 notes=?, updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [
                $data['permit_type'],
                $data['permit_number'],
                $data['issued_date'] ?: null,
                $data['expiry_date'],
                $data['notes'],
                $id,
                $tenantId,
            ]
        );

        Session::flash('success', 'Permit updated.');
        return $response->redirect("/permits/{$id}");
    }

    // ── Renew ─────────────────────────────────────────────────────────────────

    public function renew(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('permits.manage');
        $tenantId  = $request->get('tenant')->id();
        $id        = (int)$request->route('id');
        $newExpiry = trim((string)$request->input('expiry_date', ''));
        $newNumber = trim((string)$request->input('permit_number', ''));
        $db        = Database::getInstance();

        if (!$newExpiry) {
            Session::flash('error', 'New expiry date is required.');
            return $response->redirect("/permits/{$id}");
        }

        $db->statement(
            "UPDATE permits
             SET expires_at=?, permit_number=COALESCE(NULLIF(?,  ''), permit_number),
                 status='active', updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$newExpiry, $newNumber, $id, $tenantId]
        );

        Session::flash('success', 'Permit renewed to ' . $newExpiry . '.');
        return $response->redirect("/permits/{$id}");
    }

    // ── Destroy ───────────────────────────────────────────────────────────────

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('permits.manage');
        Database::getInstance()->statement(
            "DELETE FROM permits WHERE id=? AND tenant_id=?",
            [(int)$request->route('id'), $request->get('tenant')->id()]
        );
        Session::flash('success', 'Permit removed.');
        return $response->redirect('/permits');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function extractData(Request $request): array
    {
        return [
            'permit_type'        => mb_substr(trim((string)$request->input('permit_type', '')), 0, 100),
            'permit_number'      => mb_substr(trim((string)$request->input('permit_number', '')), 0, 100),
            'issuing_authority'  => mb_substr(trim((string)$request->input('issuing_authority', '')), 0, 200),
            'issued_date'        => $request->input('issued_date', ''),
            'expiry_date'        => $request->input('expiry_date', ''),
            'holder_name'        => mb_substr(trim((string)$request->input('holder_name', '')), 0, 200),
            'holder_type'        => $request->input('holder_type', 'company'),
            'holder_id'          => (int)$request->input('holder_id', 0),
            'reminder_days'      => (int)$request->input('reminder_days', 30),
            'notes'              => mb_substr(trim((string)$request->input('notes', '')), 0, 2000),
        ];
    }

    private function validate(array $data): array
    {
        $errors = [];
        if (strlen($data['permit_type']) < 2)    $errors['permit_type']   = ['Permit type is required.'];
        if (strlen($data['permit_number']) < 1)  $errors['permit_number'] = ['Permit number is required.'];
        if (empty($data['expiry_date']))          $errors['expiry_date']   = ['Expiry date is required.'];
        return $errors;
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
        if (file_exists($file)) include $file;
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
