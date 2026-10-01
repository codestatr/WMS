<?php

declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Core\{Database, Request, Response, Session};

/**
 * CustomerPortalController — authenticated customer self-service portal.
 *
 * Session guard: portal_customer_id must be set.
 * All methods call $this->guard() which redirects to /portal/login if not set.
 *
 * Sections:
 *   dashboard     — balance summary, next collection, recent invoices
 *   invoices      — paginated invoice list + show + initiate STK push
 *   payments      — payment history
 *   subscriptions — active plans and next billing dates
 *   tickets       — open/closed tickets + reply
 *   profile       — view and update name, email, phone, language
 */
class CustomerPortalController
{
    // ── Dashboard ─────────────────────────────────────────────────────────────

    public function dashboard(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $currency = $request->get('tenant')->currencyCode();

        // Outstanding balance
        $outstanding = (int)$db->scalar(
            "SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices
             WHERE tenant_id=? AND customer_id=? AND status IN ('sent','partially_paid','overdue') AND deleted_at IS NULL",
            [$tenantId, $customer['id']]
        );

        // Recent invoices
        $recentInvoices = $db->select(
            "SELECT id, invoice_number, status, total_minor, paid_minor, currency_code, issued_at, due_date
             FROM invoices
             WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL
             ORDER BY issued_at DESC LIMIT 3",
            [$tenantId, $customer['id']]
        );

        // Next collection
        $nextCollection = $db->selectOne(
            "SELECT s.scheduled_date, r.name AS route_name
             FROM schedules s
             JOIN routes r ON r.id = s.route_id
             JOIN route_stops rs ON rs.route_id = r.id
             JOIN service_locations sl ON sl.id = rs.service_location_id
             WHERE sl.customer_id=? AND s.tenant_id=?
               AND s.scheduled_date >= CURDATE() AND s.status='scheduled'
             ORDER BY s.scheduled_date ASC LIMIT 1",
            [$customer['id'], $tenantId]
        );

        // Open tickets count
        $openTickets = (int)$db->scalar(
            "SELECT COUNT(*) FROM tickets WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL AND status NOT IN ('resolved','closed')",
            [$tenantId, $customer['id']]
        );

        // Active subscription
        $subscription = $db->selectOne(
            "SELECT s.status, s.next_billing, s.next_collection, sp.name AS plan_name, sp.frequency
             FROM subscriptions s JOIN service_plans sp ON sp.id=s.plan_id
             WHERE s.tenant_id=? AND s.customer_id=? AND s.status='active' AND s.deleted_at IS NULL
             ORDER BY s.start_date DESC LIMIT 1",
            [$tenantId, $customer['id']]
        );

        // Rewards balance
        $points = (int)$db->scalar(
            "SELECT COALESCE(SUM(points),0)
             FROM reward_points WHERE tenant_id=? AND customer_id=?",
            [$tenantId, $customer['id']]
        );

        return $this->view($response, $request, $customer, 'portal/dashboard', [
            'title'          => 'My Account',
            'outstanding'    => $outstanding,
            'currency'       => $currency,
            'recentInvoices' => $recentInvoices,
            'nextCollection' => $nextCollection,
            'openTickets'    => $openTickets,
            'subscription'   => $subscription,
            'points'         => $points,
        ]);
    }

    // ── Invoices ──────────────────────────────────────────────────────────────

    public function invoices(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $page    = max(1, (int)$request->input('page', 1));
        $perPage = 10;

        $total   = (int)$db->scalar(
            "SELECT COUNT(*) FROM invoices WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL",
            [$tenantId, $customer['id']]
        );
        $invoices = $db->select(
            "SELECT id, invoice_number, status, total_minor, paid_minor, currency_code, issued_at, due_date
             FROM invoices WHERE tenant_id=? AND customer_id=? AND deleted_at IS NULL
             ORDER BY issued_at DESC LIMIT ? OFFSET ?",
            [$tenantId, $customer['id'], $perPage, ($page-1)*$perPage]
        );

        return $this->view($response, $request, $customer, 'portal/invoices', [
            'title'     => 'My Invoices',
            'invoices'  => $invoices,
            'total'     => $total,
            'page'      => $page,
            'per_page'  => $perPage,
            'last_page' => (int)ceil($total / $perPage) ?: 1,
            'currency'  => $request->get('tenant')->currencyCode(),
        ]);
    }

    public function invoiceShow(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $id      = (int)$request->route('id');

        $invoice = $db->selectOne(
            "SELECT * FROM invoices WHERE id=? AND tenant_id=? AND customer_id=? AND deleted_at IS NULL LIMIT 1",
            [$id, $tenantId, $customer['id']]
        );
        if (!$invoice) return $response->status(404)->view('errors/404');

        $items = $db->select("SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY id", [$id]);

        return $this->view($response, $request, $customer, 'portal/invoice_show', [
            'title'    => 'Invoice ' . $invoice['invoice_number'],
            'invoice'  => $invoice,
            'items'    => $items,
            'currency' => $request->get('tenant')->currencyCode(),
        ]);
    }

    public function initiatePayment(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $invoiceId   = (int)$request->route('id');
        $amountInput = trim((string)$request->input('amount', ''));
        $amountMinor = is_numeric($amountInput) && (float)$amountInput > 0
            ? (int)round((float)$amountInput * 100)
            : 0;
        $msisdn      = trim((string)$request->input('msisdn', $customer['phone'] ?? ''));

        $invoice = $db->selectOne(
            "SELECT * FROM invoices WHERE id=? AND tenant_id=? AND customer_id=? AND deleted_at IS NULL LIMIT 1",
            [$invoiceId, $tenantId, $customer['id']]
        );
        if (!$invoice) {
            Session::flash('error', 'Invoice not found.');
            return $response->redirect('/portal/invoices');
        }

        $balanceMinor = max(0, (int)$invoice['total_minor'] - (int)$invoice['paid_minor']);
        if ($amountMinor <= 0 || $amountMinor > $balanceMinor) {
            Session::flash('error', 'Please enter a valid amount.');
            return $response->redirect("/portal/invoices/{$invoiceId}");
        }

        $digits = preg_replace('/\\D/', '', $msisdn);
        if (preg_match('/^0[17][0-9]{8}$/', $digits)) {
            $msisdn = '+254' . substr($digits, 1);
        } elseif (preg_match('/^254[17][0-9]{8}$/', $digits)) {
            $msisdn = '+' . $digits;
        } elseif (preg_match('/^[1-9][0-9]{7,14}$/', $digits)) {
            $msisdn = '+' . $digits;
        } else {
            Session::flash('error', 'Enter a valid mobile number in international format.');
            return $response->redirect("/portal/invoices/{$invoiceId}");
        }

        // Throttle
        $recent = (int)$db->scalar(
            "SELECT COUNT(*) FROM momo_requests WHERE tenant_id=? AND msisdn=?
             AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR) AND type='stk_push'",
            [$tenantId, $msisdn]
        );
        if ($recent >= 3) {
            Session::flash('error', 'Too many payment requests. Please wait and try again.');
            return $response->redirect("/portal/invoices/{$invoiceId}");
        }

        $currency = $invoice['currency_code'];
        $accountRef = (string)$invoice['invoice_number'];
        try {
            $secrets = new \App\Services\SecretsService(
                $db,
                (string)env('SECRETS_KEY', str_repeat('0', 64))
            );
            $adapter = (new \App\Adapters\Payment\AdapterRegistry($db, $secrets))
                ->momoForTenant($tenantId);
            $push = $adapter->pushPrompt($msisdn, $amountMinor, $accountRef, 'Invoice ' . $accountRef);
            $pushStatus = in_array($push['status'] ?? '', ['pending','success','failed','cancelled','timeout','duplicate'], true)
                ? $push['status'] : 'failed';
            $db->insert(
                "INSERT INTO momo_requests
                    (tenant_id, provider, type, msisdn, amount_minor, currency_code,
                     account_ref, description, provider_request_id, status, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
                [$tenantId, $adapter->providerSlug(), 'stk_push', $msisdn, $amountMinor,
                 $currency, $accountRef, 'Invoice ' . $accountRef,
                 $push['request_id'] ?? null, $pushStatus]
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::getInstance()->error('Customer portal payment prompt failed', [
                'tenant_id' => $tenantId,
                'invoice_id' => $invoiceId,
                'error' => $e->getMessage(),
            ]);
            Session::flash('error', 'The payment prompt could not be sent. Please try again or contact support.');
            return $response->redirect("/portal/invoices/{$invoiceId}");
        }

        if ($pushStatus === 'failed') {
            Session::flash('error', 'The payment provider could not send the prompt. Please try again.');
        } else {
            Session::flash('success', 'Payment prompt sent to ' . $this->maskPhone($msisdn) . '. Enter your PIN to complete.');
        }
        return $response->redirect("/portal/invoices/{$invoiceId}");
    }

    // ── Payments ──────────────────────────────────────────────────────────────

    public function payments(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);

        $payments = $db->select(
            "SELECT id, amount_minor, currency_code, method, provider_ref, received_at
             FROM payments WHERE tenant_id=? AND customer_id=? AND status='completed'
             ORDER BY received_at DESC LIMIT 30",
            [$tenantId, $customer['id']]
        );

        return $this->view($response, $request, $customer, 'portal/payments', [
            'title'    => 'Payment History',
            'payments' => $payments,
            'currency' => $request->get('tenant')->currencyCode(),
        ]);
    }

    // ── Tickets ───────────────────────────────────────────────────────────────

    public function rewards(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $rewards = new \App\Services\RewardsService($db);
        $items = $db->select(
            "SELECT id, name, type, points_cost, value_minor, currency_code, stock
             FROM reward_catalogue WHERE tenant_id=? AND is_active=1
               AND (stock IS NULL OR stock > 0) ORDER BY points_cost, name",
            [$tenantId]
        );
        $redemptions = $db->select(
            "SELECT r.id, r.points_spent, r.status, r.created_at, rc.name AS reward_name
             FROM redemptions r JOIN reward_catalogue rc ON rc.id=r.catalogue_id
             WHERE r.tenant_id=? AND r.customer_id=?
             ORDER BY r.created_at DESC LIMIT 20",
            [$tenantId, $customer['id']]
        );
        return $this->view($response, $request, $customer, 'portal/rewards', [
            'title' => 'Rewards', 'balance' => $rewards->balance((int)$customer['id'], $tenantId),
            'items' => $items, 'redemptions' => $redemptions,
        ]);
    }

    public function redeemReward(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        try {
            (new \App\Services\RewardsService($db))->redeem(
                (int)$customer['id'], $tenantId, (int)$request->route('id')
            );
            Session::flash('success', 'Reward redemption submitted.');
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        return $response->redirect('/portal/rewards');
    }

    public function tickets(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $filter  = (string)$request->input('filter', 'open');
        if (!in_array($filter, ['open', 'closed', ''], true)) $filter = 'open';

        $where    = 'tenant_id=? AND customer_id=? AND deleted_at IS NULL';
        $bindings = [$tenantId, $customer['id']];
        if ($filter === 'open')   { $where .= " AND status NOT IN ('resolved','closed')"; }
        if ($filter === 'closed') { $where .= " AND status IN ('resolved','closed')"; }

        $tickets = $db->select(
            "SELECT id, reference, subject, status, priority, created_at, updated_at
             FROM tickets WHERE {$where} ORDER BY updated_at DESC LIMIT 30",
            $bindings
        );

        return $this->view($response, $request, $customer, 'portal/tickets', [
            'title'   => 'My Tickets',
            'tickets' => $tickets,
            'filter'  => $filter,
        ]);
    }

    public function ticketShow(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $id     = (int)$request->route('id');
        $ticket = $db->selectOne(
            "SELECT * FROM tickets WHERE id=? AND tenant_id=? AND customer_id=? AND deleted_at IS NULL LIMIT 1",
            [$id, $tenantId, $customer['id']]
        );
        if (!$ticket) return $response->status(404)->view('errors/404');

        $replies = $db->select(
            "SELECT tr.*, u.name AS author_name FROM ticket_replies tr
             LEFT JOIN users u ON u.id = tr.user_id
             WHERE tr.ticket_id=? AND tr.tenant_id=? AND tr.is_internal=0 ORDER BY tr.created_at ASC",
            [$id, $tenantId]
        );

        return $this->view($response, $request, $customer, 'portal/ticket_show', [
            'title'   => 'Ticket ' . $ticket['reference'],
            'ticket'  => $ticket,
            'replies' => $replies,
        ]);
    }

    public function ticketReply(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $id      = (int)$request->route('id');
        $body    = mb_substr(trim((string)$request->input('body', '')), 0, 5000);

        $ticket  = $db->selectOne(
            "SELECT id, status FROM tickets WHERE id=? AND tenant_id=? AND customer_id=? AND deleted_at IS NULL LIMIT 1",
            [$id, $tenantId, $customer['id']]
        );

        if (!$ticket || $ticket['status'] === 'closed') {
            Session::flash('error', 'Ticket not found or already closed.');
            return $response->redirect('/portal/tickets');
        }

        if (strlen($body) < 2) {
            Session::flash('error', 'Reply cannot be empty.');
            return $response->redirect("/portal/tickets/{$id}");
        }

        $db->insert(
            "INSERT INTO ticket_replies (ticket_id, tenant_id, customer_id, body, created_at)
             VALUES (?,?,?, ?,NOW())",
            [$id, $tenantId, $customer['id'], $body]
        );

        $db->statement(
            "UPDATE tickets SET status=IF(status='resolved','open',status), updated_at=NOW()
             WHERE id=? AND tenant_id=? AND customer_id=? AND deleted_at IS NULL",
            [$id, $tenantId, $customer['id']]
        );

        Session::flash('success', 'Reply sent.');
        return $response->redirect("/portal/tickets/{$id}");
    }

    public function openTicket(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        $subject  = mb_substr(trim((string)$request->input('subject', '')), 0, 200);
        $body     = mb_substr(trim((string)$request->input('body', '')), 0, 5000);
        $category = trim((string)$request->input('category', 'general'));

        if (strlen($subject) < 3 || strlen($body) < 5) {
            Session::flash('error', 'Subject and description are required.');
            return $response->redirect('/portal/tickets');
        }

        $ref = 'TKT-' . strtoupper(bin2hex(random_bytes(3)));
        $id  = $db->insert(
            "INSERT INTO tickets
                (tenant_id, customer_id, reference, subject, category, status, priority, origin, locale, created_at, updated_at)
             VALUES (?,?,?,?,?,'open','medium','web',?,NOW(),NOW())",
            [$tenantId, $customer['id'], $ref, $subject, $category, (string)Session::get('user_locale', 'en')]
        );

        $db->insert(
            "INSERT INTO ticket_replies (ticket_id, tenant_id, customer_id, body, created_at)
             VALUES (?,?,?, ?,NOW())",
            [$id, $tenantId, $customer['id'], $body]
        );

        Session::flash('success', 'Support ticket opened. Reference: ' . $ref);
        return $response->redirect("/portal/tickets/{$id}");
    }

    // ── Profile ───────────────────────────────────────────────────────────────

    public function profile(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);
        return $this->view($response, $request, $customer, 'portal/profile', [
            'title'    => 'My Profile',
            'customer' => $customer,
            'errors'   => [],
        ]);
    }

    public function updateProfile(Request $request, Response $response): Response
    {
        [$customer, $tenantId, $db] = $this->guard($request, $response);

        $name   = mb_substr(trim((string)$request->input('name', '')), 0, 200);
        $email  = strtolower(trim((string)$request->input('email', '')));
        $locale = trim((string)$request->input('language', 'en'));

        if (strlen($name) < 2) {
            Session::flash('error', 'Name is required.');
            return $response->redirect('/portal/profile');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Enter a valid email address.');
            return $response->redirect('/portal/profile');
        }
        if (!in_array($locale, config('app.supported_locales', ['en', 'sw']), true)) {
            $locale = (string)($customer['language'] ?? config('app.locale', 'en'));
        }
        if ($email !== '') {
            $duplicate = $db->scalar(
                "SELECT id FROM customers WHERE tenant_id=? AND email=? AND id<>?
                   AND deleted_at IS NULL LIMIT 1",
                [$tenantId, $email, $customer['id']]
            );
            if ($duplicate) {
                Session::flash('error', 'That email address is already used by another account.');
                return $response->redirect('/portal/profile');
            }
        }

        $db->statement(
            "UPDATE customers SET name=?, email=?, language=?, updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [$name, $email ?: null, $locale, $customer['id'], $tenantId]
        );
        Session::set('user_locale', $locale);

        // Persist locale preference for USSD/SMS too
        $db->statement(
            "INSERT INTO user_locale_preferences (tenant_id, msisdn, locale, updated_at)
             VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE locale=?, updated_at=NOW()",
            [$tenantId, $customer['phone'], $locale, $locale]
        );

        Session::flash('success', 'Profile updated.');
        return $response->redirect('/portal/profile');
    }

    // ── Guard ─────────────────────────────────────────────────────────────────

    /**
     * Verify portal session and return [customer, tenantId, db].
     * Redirects to login on failure — caller should never proceed after redirect.
     */
    private function guard(Request $request, Response $response): array
    {
        $customerId = (int)Session::get('portal_customer_id');
        $tenantId   = (int)Session::get('portal_tenant_id');
        $requestTenantId = (int) ($request->get('tenant')?->id() ?? 0);

        if (!$customerId || !$tenantId || $tenantId !== $requestTenantId) {
            Session::remove('portal_customer_id');
            Session::remove('portal_tenant_id');
            // Throw redirect to halt execution — router catches it
            throw new \App\Core\Exceptions\AuthorizationException('portal_login_required');
        }

        $db       = Database::getInstance();
        $customer = $db->selectOne(
            "SELECT * FROM customers WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1",
            [$customerId, $tenantId]
        );

        if (!$customer) {
            Session::remove('portal_customer_id');
            Session::remove('portal_tenant_id');
            throw new \App\Core\Exceptions\AuthorizationException('portal_login_required');
        }

        return [$customer, $tenantId, $db];
    }

    private function maskPhone(string $phone): string
    {
        return substr($phone, 0, 4) . '****' . substr($phone, -3);
    }

    private function view(Response $res, mixed $requestContext, array $customer, string $view, array $data): Response
    {
        $httpRequest = $requestContext instanceof Request ? $requestContext : new Request();
        ob_start();
        extract(array_merge($data, [
            'customer' => $customer,
            'locale'   => $httpRequest->get('locale', 'en'),
            'isRtl'    => $httpRequest->get('is_rtl', false),
            'tenant'   => $httpRequest->get('tenant'),
        ]));
        $f = base_path("app/Views/{$view}.php");
        if (file_exists($f)) include $f;
        $content = ob_get_clean();

        return $res->view('layouts/portal', array_merge($data, [
            'content'  => $content,
            'locale'   => $httpRequest->get('locale', 'en'),
            'isRtl'    => $httpRequest->get('is_rtl', false),
            'tenant'   => $httpRequest->get('tenant'),
            'customer' => $customer,
        ]));
    }
}
