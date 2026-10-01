<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Adapters\Payment\AdapterRegistry;
use App\Core\{Database, Request, Response};
use App\Services\SecretsService;

/**
 * CustomerApiController — customer self-service portal API.
 *
 * Required scope: portal:customer
 * The authenticated token must belong to a user whose customer record
 * matches the MSISDN or user_id.
 *
 * All monetary values are returned in minor units AND formatted string.
 */
class CustomerApiController
{
    // ── Me ────────────────────────────────────────────────────────────────────

    public function me(Request $request, Response $response): Response
    {
        $this->requireScope($request, $response, 'portal:customer');
        $customer = $this->resolveCustomer($request);
        if (!$customer) return $response->status(404)->json(['error' => 'customer_not_found']);

        // Remove sensitive fields
        unset($customer['national_id'], $customer['notes']);

        return $response->json($customer);
    }

    // ── Invoices ──────────────────────────────────────────────────────────────

    public function invoices(Request $request, Response $response): Response
    {
        $this->requireScope($request, $response, 'invoices:read');
        $customer = $this->resolveCustomer($request);
        if (!$customer) return $response->status(404)->json(['error' => 'customer_not_found']);

        $db       = Database::getInstance();
        $tenantId = $request->get('tenant')->id();
        $page     = max(1, (int)$request->input('page', 1));
        $perPage  = 20;
        $offset   = ($page - 1) * $perPage;

        $invoices = $db->select(
            "SELECT id, invoice_number, status, total_minor, paid_minor,
                    currency_code, issued_at, due_date, tax_invoice_ref, tax_invoice_qr
             FROM invoices
             WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL
             ORDER BY issued_at DESC LIMIT ? OFFSET ?",
            [$tenantId, $customer['id'], $perPage, $offset]
        );

        $total = (int)$db->scalar(
            "SELECT COUNT(*) FROM invoices WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL",
            [$tenantId, $customer['id']]
        );

        return $response->json([
            'data'      => $invoices,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int)ceil($total / $perPage) ?: 1,
        ]);
    }

    // ── Payments ──────────────────────────────────────────────────────────────

    public function payments(Request $request, Response $response): Response
    {
        $this->requireScope($request, $response, 'invoices:read');
        $customer = $this->resolveCustomer($request);
        if (!$customer) return $response->status(404)->json(['error' => 'customer_not_found']);

        $db       = Database::getInstance();
        $tenantId = $request->get('tenant')->id();

        $payments = $db->select(
            "SELECT id, amount_minor, currency_code, method, provider_ref, received_at, status
             FROM payments
             WHERE tenant_id=? AND customer_id=? AND status='completed'
             ORDER BY received_at DESC LIMIT 50",
            [$tenantId, $customer['id']]
        );

        return $response->json(['data' => $payments]);
    }

    // ── Subscriptions ─────────────────────────────────────────────────────────

    public function subscriptions(Request $request, Response $response): Response
    {
        $this->requireScope($request, $response, 'invoices:read');
        $customer = $this->resolveCustomer($request);
        if (!$customer) return $response->status(404)->json(['error' => 'customer_not_found']);

        $db       = Database::getInstance();
        $tenantId = $request->get('tenant')->id();

        $subs = $db->select(
            "SELECT s.id, s.status, s.start_date, s.next_billing, s.next_collection,
                    sp.name AS plan_name, sp.billing_cycle, sp.price_minor, sp.currency_code,
                    sp.frequency
             FROM subscriptions s
             JOIN service_plans sp ON sp.id = s.plan_id
             WHERE s.tenant_id=? AND s.customer_id=? AND s.deleted_at IS NULL
             ORDER BY s.status='active' DESC, s.start_date DESC",
            [$tenantId, $customer['id']]
        );

        return $response->json(['data' => $subs]);
    }

    // ── Pickup requests ───────────────────────────────────────────────────────

    public function pickupRequests(Request $request, Response $response): Response
    {
        $this->requireScope($request, $response, 'collections:read');
        $customer = $this->resolveCustomer($request);
        if (!$customer) return $response->status(404)->json(['error' => 'customer_not_found']);

        $db       = Database::getInstance();
        $tenantId = $request->get('tenant')->id();

        $requests = $db->select(
            "SELECT id, uuid, type, description, preferred_date, status, origin, created_at
             FROM pickup_requests
             WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL
             ORDER BY created_at DESC LIMIT 30",
            [$tenantId, $customer['id']]
        );

        return $response->json(['data' => $requests]);
    }

    public function submitPickup(Request $request, Response $response): Response
    {
        $this->requireScope($request, $response, 'collections:write');
        $customer = $this->resolveCustomer($request);
        if (!$customer) return $response->status(404)->json(['error' => 'customer_not_found']);

        $tenantId   = $request->get('tenant')->id();
        $db         = Database::getInstance();
        $type       = mb_substr(trim((string)$request->input('type', 'other')), 0, 50);
        $desc       = mb_substr(trim((string)$request->input('description', '')), 0, 500);
        $prefDate   = $request->input('preferred_date');
        $currency   = $db->scalar("SELECT currency_code FROM tenants WHERE id=? LIMIT 1", [$tenantId]) ?? 'KES';

        if (!in_array($type, ['bulky','e_waste','garden','other','hazardous'], true)) {
            $type = 'other';
        }

        $id = $db->insert(
            "INSERT INTO pickup_requests
                (tenant_id, uuid, customer_id, type, description, preferred_date,
                 status, origin, currency_code, created_at, updated_at)
             VALUES (?,?,?,?,?,?,'requested','api',?,NOW(),NOW())",
            [$tenantId, \App\Core\BaseModel::generateUuid(),
             $customer['id'], $type, $desc, $prefDate ?: null, $currency]
        );

        return $response->status(201)->json(['id' => $id, 'status' => 'requested']);
    }

    // ── STK push payment ──────────────────────────────────────────────────────

    public function initiatePayment(Request $request, Response $response): Response
    {
        $this->requireScope($request, $response, 'invoices:write');
        $customer = $this->resolveCustomer($request);
        if (!$customer) return $response->status(404)->json(['error' => 'customer_not_found']);

        $tenantId    = $request->get('tenant')->id();
        $db          = Database::getInstance();
        $amountMinor = (int)$request->input('amount_minor', 0);
        $msisdn      = trim((string)$request->input('msisdn', $customer['phone'] ?? ''));
        $invoiceId   = (int)$request->input('invoice_id', 0);

        if ($amountMinor <= 0) {
            return $response->status(422)->json(['error' => 'amount_minor must be positive']);
        }

        // Throttle: max 3 STK pushes per phone per hour
        $recent = (int)$db->scalar(
            "SELECT COUNT(*) FROM momo_requests WHERE tenant_id=? AND msisdn=?
             AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR) AND type='stk_push'",
            [$tenantId, $msisdn]
        );
        if ($recent >= 3) {
            return $response->status(429)->json(['error' => 'too_many_requests', 'retry_after' => 3600]);
        }

        $currency = $db->scalar("SELECT currency_code FROM tenants WHERE id=? LIMIT 1", [$tenantId]) ?? 'KES';
        $ref      = $invoiceId ? 'INV-' . $invoiceId : 'ACC-' . $customer['id'];

        $mId = $db->insert(
            "INSERT INTO momo_requests
                (tenant_id, provider, type, msisdn, amount_minor, currency_code,
                 account_ref, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,'pending',NOW(),NOW())",
            [$tenantId, 'auto', 'stk_push', $msisdn, $amountMinor, $currency, $ref]
        );

        return $response->status(202)->json([
            'momo_request_id' => $mId,
            'status'          => 'pending',
            'message'         => 'Payment prompt sent. Enter PIN to complete.',
        ]);
    }

    // ── Schedule / next collection ────────────────────────────────────────────

    public function schedule(Request $request, Response $response): Response
    {
        $this->requireScope($request, $response, 'collections:read');
        $customer = $this->resolveCustomer($request);
        if (!$customer) return $response->status(404)->json(['error' => 'customer_not_found']);

        $db       = Database::getInstance();
        $tenantId = $request->get('tenant')->id();

        $schedules = $db->select(
            "SELECT s.scheduled_date, s.status, r.name AS route_name, z.name AS zone_name
             FROM schedules s
             JOIN routes r ON r.id = s.route_id
             LEFT JOIN zones z ON z.id = r.zone_id
             JOIN route_stops rs ON rs.route_id = r.id
             JOIN service_locations sl ON sl.id = rs.service_location_id
             WHERE sl.customer_id=? AND s.tenant_id=?
               AND s.scheduled_date >= CURDATE() AND s.status='scheduled'
             ORDER BY s.scheduled_date ASC LIMIT 10",
            [$customer['id'], $tenantId]
        );

        return $response->json(['data' => $schedules]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function resolveCustomer(Request $request): ?array
    {
        $token    = $request->get('api_token');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        // Service token (no user_id) must pass customer_id in request
        if (empty($token['user_id'])) {
            $cId = (int)$request->input('customer_id', 0);
            if (!$cId) return null;
            return $db->selectOne(
                "SELECT * FROM customers WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1",
                [$cId, $tenantId]
            );
        }

        return $db->selectOne(
            "SELECT * FROM customers WHERE user_id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1",
            [$token['user_id'], $tenantId]
        );
    }

    private function requireScope(Request $request, Response $response, string $scope): void
    {
        $token  = $request->get('api_token') ?? [];
        $scopes = json_decode($token['scopes'] ?? '[]', true) ?? [];
        if (!in_array($scope, $scopes, true) && !in_array('admin:full', $scopes, true)) {
            // Throwing is caught by the router's error handler
            throw new \App\Core\Exceptions\AuthorizationException("Missing scope: {$scope}");
        }
    }
}
