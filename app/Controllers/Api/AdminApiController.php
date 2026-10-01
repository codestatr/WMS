<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\{Database, Request, Response};
use App\Core\Exceptions\AuthorizationException;
use App\Services\WebhookService;

/**
 * AdminApiController — REST endpoints for third-party integrations.
 *
 * Required scope: admin:full  OR  per-resource scope (see below).
 * All responses are JSON. Pagination via page + per_page query params.
 * Dates in ISO-8601. Money in minor units.
 *
 * Resources:
 *   GET    /api/v1/customers          customers:read
 *   POST   /api/v1/customers          customers:write
 *   GET    /api/v1/customers/{id}     customers:read
 *   PUT    /api/v1/customers/{id}     customers:write
 *
 *   GET    /api/v1/invoices           invoices:read
 *   GET    /api/v1/invoices/{id}      invoices:read
 *   POST   /api/v1/invoices           invoices:write
 *   POST   /api/v1/invoices/{id}/pay  invoices:write
 *
 *   GET    /api/v1/payments           invoices:read
 *
 *   GET    /api/v1/collectors         collectors:read
 *   PUT    /api/v1/collectors/{id}    collectors:write
 *
 *   GET    /api/v1/waste-records      waste:read
 *   POST   /api/v1/waste-records      waste:write
 */
class AdminApiController
{
    // ── Customers ─────────────────────────────────────────────────────────────

    public function listCustomers(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'customers:read');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        [$rows, $total, $page, $perPage] = $this->paginate($db, 'customers', $tenantId, $request, [
            'status' => $request->input('status'),
            'type'   => $request->input('type'),
            'search' => $request->input('search'),
        ]);
        return $this->paginatedJson($response, $rows, $total, $page, $perPage);
    }

    public function getCustomer(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'customers:read');
        $row = $this->findOrFail($request, $response, 'customers');
        unset($row['national_id']); // never expose via API
        return $response->json($row);
    }

    public function createCustomer(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'customers:write');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $data     = $request->only(['name','phone','email','type','language']);

        if (empty($data['name']) || empty($data['phone'])) {
            return $response->status(422)->json(['error' => 'name and phone are required']);
        }

        $id = $db->insert(
            "INSERT INTO customers
                (tenant_id, uuid, name, phone, email, type, language, status, registered_via, source, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,'pending','api','api',NOW(),NOW())",
            [
                $tenantId, \App\Core\BaseModel::generateUuid(),
                $data['name'], $data['phone'], $data['email'] ?? null,
                $data['type'] ?? 'household', $data['language'] ?? 'en',
            ]
        );

        $this->webhook($tenantId, 'customer.registered', ['customer_id' => $id]);
        return $response->status(201)->json(['id' => $id]);
    }

    public function updateCustomer(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'customers:write');
        $row = $this->findOrFail($request, $response, 'customers');
        $db  = Database::getInstance();
        $data = $request->only(['name','phone','email','type','language','status']);

        $db->statement(
            "UPDATE customers SET name=COALESCE(NULLIF(?,''),name), phone=COALESCE(NULLIF(?,''),phone),
             email=COALESCE(?,email), type=COALESCE(NULLIF(?,''),type),
             language=COALESCE(NULLIF(?,''),language), status=COALESCE(NULLIF(?,''),status),
             updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [
                $data['name'] ?? null, $data['phone'] ?? null, $data['email'] ?? null,
                $data['type'] ?? null, $data['language'] ?? null, $data['status'] ?? null,
                $row['id'], $request->get('tenant')->id(),
            ]
        );
        return $response->json(['updated' => true]);
    }

    // ── Invoices ──────────────────────────────────────────────────────────────

    public function listInvoices(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'invoices:read');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $where    = 'tenant_id=? AND deleted_at IS NULL';
        $bindings = [$tenantId];

        if ($status = $request->input('status')) {
            $where    .= ' AND status=?';
            $bindings[] = $status;
        }
        if ($cid = (int)$request->input('customer_id')) {
            $where    .= ' AND customer_id=?';
            $bindings[] = $cid;
        }

        $page     = max(1, (int)$request->input('page', 1));
        $perPage  = min(100, max(1, (int)$request->input('per_page', 20)));
        $total    = (int)$db->scalar("SELECT COUNT(*) FROM invoices WHERE {$where}", $bindings);
        $rows     = $db->select(
            "SELECT id, invoice_number, customer_id, status, total_minor, paid_minor,
                    currency_code, issued_at, due_date, tax_invoice_ref
             FROM invoices WHERE {$where} ORDER BY issued_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, ($page-1)*$perPage])
        );
        return $this->paginatedJson($response, $rows, $total, $page, $perPage);
    }

    public function getInvoice(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'invoices:read');
        $row   = $this->findOrFail($request, $response, 'invoices');
        $items = Database::getInstance()->select(
            "SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY id", [$row['id']]
        );
        $row['items'] = $items;
        return $response->json($row);
    }

    public function recordPayment(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'invoices:write');
        $tenantId  = $request->get('tenant')->id();
        $invoiceId = (int)$request->route('id');
        $db        = Database::getInstance();

        $invoice = $db->selectOne(
            "SELECT * FROM invoices WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1",
            [$invoiceId, $tenantId]
        );
        if (!$invoice) return $response->status(404)->json(['error' => 'invoice_not_found']);

        $amountMinor = (int)$request->input('amount_minor', 0);
        $method      = mb_substr(trim((string)$request->input('method', 'api')), 0, 30);
        $ref         = mb_substr(trim((string)$request->input('provider_ref', '')), 0, 100);

        if ($amountMinor <= 0) {
            return $response->status(422)->json(['error' => 'amount_minor must be positive']);
        }

        $pid = $db->insert(
            "INSERT INTO payments
                (tenant_id, customer_id, invoice_id, amount_minor, currency_code,
                 method, provider_ref, status, received_at, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,'completed',NOW(),NOW(),NOW())",
            [$tenantId, $invoice['customer_id'], $invoiceId, $amountMinor,
             $invoice['currency_code'], $method, $ref]
        );

        $this->webhook($tenantId, 'payment.received', ['payment_id' => $pid, 'invoice_id' => $invoiceId]);
        return $response->status(201)->json(['payment_id' => $pid]);
    }

    // ── Payments ──────────────────────────────────────────────────────────────

    public function listPayments(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'invoices:read');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $page     = max(1, (int)$request->input('page', 1));
        $perPage  = min(100, max(1, (int)$request->input('per_page', 20)));

        $where    = 'tenant_id=? AND status=?';
        $bindings = [$tenantId, 'completed'];
        if ($cid = (int)$request->input('customer_id')) {
            $where .= ' AND customer_id=?'; $bindings[] = $cid;
        }

        $total = (int)$db->scalar("SELECT COUNT(*) FROM payments WHERE {$where}", $bindings);
        $rows  = $db->select(
            "SELECT id, customer_id, invoice_id, amount_minor, currency_code,
                    method, provider_ref, received_at
             FROM payments WHERE {$where} ORDER BY received_at DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, ($page-1)*$perPage])
        );
        return $this->paginatedJson($response, $rows, $total, $page, $perPage);
    }

    // ── Collectors ────────────────────────────────────────────────────────────

    public function listCollectors(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'collectors:read');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $page     = max(1, (int)$request->input('page', 1));
        $perPage  = min(100, max(1, (int)$request->input('per_page', 20)));
        $total    = (int)$db->scalar("SELECT COUNT(*) FROM collectors WHERE tenant_id=? AND deleted_at IS NULL", [$tenantId]);
        $rows     = $db->select(
            "SELECT c.id, c.phone, c.status, c.zones, c.created_at,
                    u.name, u.email
             FROM collectors c
             JOIN users u ON u.id = c.user_id
             WHERE c.tenant_id=? AND c.deleted_at IS NULL
             ORDER BY u.name ASC LIMIT ? OFFSET ?",
            [$tenantId, $perPage, ($page-1)*$perPage]
        );
        return $this->paginatedJson($response, $rows, $total, $page, $perPage);
    }

    // ── Waste records ─────────────────────────────────────────────────────────

    public function listWasteRecords(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'waste:read');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $from     = $request->input('from', date('Y-m-01'));
        $to       = $request->input('to',   date('Y-m-d'));
        $page     = max(1, (int)$request->input('page', 1));
        $perPage  = min(100, max(1, (int)$request->input('per_page', 20)));
        $total    = (int)$db->scalar(
            "SELECT COUNT(*) FROM waste_records WHERE tenant_id=? AND DATE(trip_date) BETWEEN ? AND ?",
            [$tenantId, $from, $to]
        );
        $rows = $db->select(
            "SELECT id, waste_category_id, weight_kg, vehicle_id, driver_id, facility_id,
                    trip_date
             FROM waste_records WHERE tenant_id=? AND DATE(trip_date) BETWEEN ? AND ?
             ORDER BY trip_date DESC LIMIT ? OFFSET ?",
            [$tenantId, $from, $to, $perPage, ($page-1)*$perPage]
        );
        return $this->paginatedJson($response, $rows, $total, $page, $perPage);
    }

    public function createWasteRecord(Request $request, Response $response): Response
    {
        $this->requireScope($request, 'waste:write');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $weightKg = (float)$request->input('weight_kg', 0);
        $tripDate = (string)($request->input('trip_date') ?: date('Y-m-d'));
        $categoryId = $request->input('waste_category_id');

        if ($categoryId === null || $categoryId === '' || (int)$categoryId <= 0) {
            return $response->status(422)->json(['error' => 'waste_category_id is required']);
        }
        if ($weightKg <= 0) {
            return $response->status(422)->json(['error' => 'weight_kg must be positive']);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tripDate) || !strtotime($tripDate)) {
            return $response->status(422)->json(['error' => 'trip_date must be a valid date in YYYY-MM-DD format']);
        }

        $id = $db->insert(
            "INSERT INTO waste_records
                (tenant_id, waste_category_id, weight_kg, vehicle_id, driver_id,
                 facility_id, source, trip_date, created_at, updated_at)
             VALUES (?,?,?,?,?,?,'api',?,NOW(),NOW())",
            [
                $tenantId,
                (int)$categoryId,
                $weightKg,
                $request->input('vehicle_id')  ? (int)$request->input('vehicle_id')  : null,
                $request->input('driver_id')   ? (int)$request->input('driver_id')   : null,
                $request->input('facility_id') ? (int)$request->input('facility_id') : null,
                $tripDate,
            ]
        );
        return $response->status(201)->json(['id' => $id]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function requireScope(Request $request, string $scope): void
    {
        $token  = $request->get('api_token') ?? [];
        $scopes = json_decode($token['scopes'] ?? '[]', true) ?? [];
        if (!in_array($scope, $scopes, true) && !in_array('admin:full', $scopes, true)) {
            throw new AuthorizationException("Missing scope: {$scope}");
        }
    }

    private function findOrFail(Request $request, Response $response, string $table): array
    {
        $id       = (int)$request->route('id');
        $tenantId = $request->get('tenant')->id();
        $row      = Database::getInstance()->selectOne(
            "SELECT * FROM `{$table}` WHERE id=? AND tenant_id=? LIMIT 1",
            [$id, $tenantId]
        );
        if (!$row) {
            // Terminate via exception — router catches it
            throw new \App\Core\Exceptions\NotFoundException("{$table} #{$id} not found");
        }
        return $row;
    }

    private function paginate(
        Database $db, string $table, int $tenantId,
        Request $request, array $filters = []
    ): array {
        $where    = 'tenant_id=? AND deleted_at IS NULL';
        $bindings = [$tenantId];

        foreach ($filters as $col => $val) {
            if ($val === null || $val === '') continue;
            if ($col === 'search') {
                $where    .= ' AND (name LIKE ? OR phone LIKE ?)';
                $s         = '%' . $val . '%';
                $bindings  = array_merge($bindings, [$s, $s]);
            } else {
                $where    .= " AND `{$col}`=?";
                $bindings[] = $val;
            }
        }

        $page    = max(1, (int)$request->input('page', 1));
        $perPage = min(100, max(1, (int)$request->input('per_page', 20)));
        $total   = (int)$db->scalar("SELECT COUNT(*) FROM `{$table}` WHERE {$where}", $bindings);
        $rows    = $db->select(
            "SELECT * FROM `{$table}` WHERE {$where} ORDER BY id DESC LIMIT ? OFFSET ?",
            array_merge($bindings, [$perPage, ($page-1)*$perPage])
        );
        return [$rows, $total, $page, $perPage];
    }

    private function paginatedJson(Response $response, array $rows, int $total, int $page, int $perPage): Response
    {
        return $response->json([
            'data'      => $rows,
            'meta'      => [
                'total'     => $total,
                'page'      => $page,
                'per_page'  => $perPage,
                'last_page' => (int)ceil($total / $perPage) ?: 1,
            ],
        ]);
    }

    private function webhook(int $tenantId, string $event, array $payload): void
    {
        try {
            (new WebhookService(Database::getInstance()))->dispatch($tenantId, $event, $payload);
        } catch (\Throwable) {}
    }
}
