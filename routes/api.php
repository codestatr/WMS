<?php

declare(strict_types=1);

use App\Core\Router;

/**
 * API routes — Phase 1 stubs.
 
 *
 * @var Router $router
 */

$router->group(['prefix' => '/api/v1', 'middleware' => ['api_auth']], function (Router $r) {
    $requireTicketScope = static function ($req, string $scope): array {
        $token = $req->get('api_token') ?? [];
        $scopes = json_decode($token['scopes'] ?? '[]', true) ?: [];
        if (!in_array($scope, $scopes, true) && !in_array('admin:full', $scopes, true)) {
            throw new \App\Core\Exceptions\AuthorizationException('Missing scope: ' . $scope);
        }
        return $token;
    };

    $r->get('/tickets', function ($req, $res) use ($requireTicketScope) {
        $token = $requireTicketScope($req, 'tickets:read');
        $db = \App\Core\Database::getInstance();
        return $res->json(['data' => $db->select(
            'SELECT id, reference, customer_id, category, priority, subject, status, origin, created_at, updated_at FROM tickets WHERE tenant_id=? AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 200',
            [(int)($token['tenant_id'] ?? 0)]
        )]);
    });

    $r->post('/tickets', function ($req, $res) use ($requireTicketScope) {
        $token = $requireTicketScope($req, 'tickets:write');
        $tenantId = (int)($token['tenant_id'] ?? 0);
        $subject = trim((string)$req->input('subject', ''));
        $body = trim((string)$req->input('body', ''));
        if ($tenantId < 1 || $subject === '' || $body === '' || mb_strlen($subject) > 255) {
            return $res->status(422)->json(['error' => 'subject (max 255 chars) and body are required']);
        }
        $db = \App\Core\Database::getInstance();
        $ref = 'API-' . strtoupper(bin2hex(random_bytes(5)));
        $id = $db->insert(
            "INSERT INTO tickets (tenant_id,reference,customer_id,category,priority,subject,status,origin,created_at,updated_at) VALUES (?,?,NULL,?,?,?,'open','api',NOW(),NOW())",
            [$tenantId, $ref, substr((string)$req->input('category','general'),0,80), in_array($req->input('priority','medium'), ['low','medium','high','urgent'], true) ? $req->input('priority','medium') : 'medium', $subject]
        );
        $db->insert('INSERT INTO ticket_replies (tenant_id,ticket_id,body,is_internal,created_at) VALUES (?,?,?,0,NOW())', [$tenantId, $id, $body]);
        return $res->status(201)->json(['id' => $id, 'reference' => $ref, 'status' => 'open']);
    });

    $r->get('/tickets/{id}', function ($req, $res) use ($requireTicketScope) {
        $token = $requireTicketScope($req, 'tickets:read');
        $db = \App\Core\Database::getInstance();
        $ticket = $db->selectOne('SELECT id,reference,customer_id,category,priority,subject,status,origin,created_at,updated_at FROM tickets WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1', [(int)$req->route('id'), (int)($token['tenant_id'] ?? 0)]);
        if (!$ticket) return $res->status(404)->json(['error' => 'Ticket not found']);
        $ticket['replies'] = $db->select('SELECT id,body,is_internal,created_at FROM ticket_replies WHERE ticket_id=? AND tenant_id=? AND is_internal=0 ORDER BY created_at ASC', [$ticket['id'], $token['tenant_id']]);
        return $res->json($ticket);
    });

    $r->post('/tickets/{id}/replies', function ($req, $res) use ($requireTicketScope) {
        $token = $requireTicketScope($req, 'tickets:write');
        $tenantId = (int)($token['tenant_id'] ?? 0);
        $id = (int)$req->route('id');
        $body = trim((string)$req->input('body',''));
        if ($body === '') return $res->status(422)->json(['error' => 'body is required']);
        $db = \App\Core\Database::getInstance();
        if (!$db->selectOne('SELECT id FROM tickets WHERE id=? AND tenant_id=? AND deleted_at IS NULL LIMIT 1', [$id,$tenantId])) return $res->status(404)->json(['error' => 'Ticket not found']);
        $replyId = $db->insert('INSERT INTO ticket_replies (tenant_id,ticket_id,body,is_internal,created_at) VALUES (?,?,?,0,NOW())', [$tenantId,$id,$body]);
        $db->statement('UPDATE tickets SET updated_at=NOW() WHERE id=? AND tenant_id=?', [$id,$tenantId]);
        return $res->status(201)->json(['id' => $replyId, 'ticket_id' => $id]);
    });
});

$router->group(['prefix' => '/api/v1', 'middleware' => ['api_auth']], function (Router $r) {

    // Health (no auth required — overridden before group)
    $r->get('/ping', fn($req, $res) => $res->json(['pong' => true, 'time' => date('c')]));
});

// IoT ingestion endpoints — registered regardless of iot_enabled;
// the controller checks the flag and returns 404 when disabled.
$router->post('/api/iot/v1/telemetry',         'Api\IoTIngestController@telemetry');
$router->get ('/api/iot/v1/commands',          'Api\IoTIngestController@commands');
$router->post('/api/iot/v1/commands/{id}/ack', 'Api\IoTIngestController@ackCommand');

// ── Phase 6: SMS encoding API (no auth — called from public USSD pages too) ──
$router->post('/api/v1/sms/encode-info', function ($req, $res) {
    $text = (string) $req->input('text', '');
    if (mb_strlen($text) > 5000) {
        return $res->status(422)->json(['error' => 'Text too long']);
    }
    return $res->json(\App\Services\SmsEncodingService::info($text));
});

// ── Phase 6: USSD menu API (returns JSON menu tree for admin UI) ─────────────
$router->group(['prefix' => '/api/v1', 'middleware' => ['api_auth']], function (Router $r) {

    // List USSD sessions for a tenant
    $r->get('/ussd/sessions', function ($req, $res) {
        $tenantId = (int) ($req->get('api_token')['tenant_id'] ?? 0);
        $db       = \App\Core\Database::getInstance();
        $sessions = $db->select(
            "SELECT id, session_id, msisdn, state, locale, is_active, created_at, updated_at
             FROM ussd_sessions WHERE tenant_id = ? ORDER BY updated_at DESC LIMIT 50",
            [$tenantId]
        );
        return $res->json($sessions);
    });

    // List keyword aliases for a tenant
    $r->get('/sms/keywords', function ($req, $res) {
        $tenantId = (int) ($req->get('api_token')['tenant_id'] ?? 0);
        $db       = \App\Core\Database::getInstance();
        $aliases  = $db->select(
            "SELECT * FROM keyword_aliases WHERE tenant_id = ? OR tenant_id IS NULL ORDER BY locale_code, action",
            [$tenantId]
        );
        return $res->json($aliases);
    });

    // SMS outbox stats
    $r->get('/sms/stats', function ($req, $res) {
        $tenantId = (int) ($req->get('api_token')['tenant_id'] ?? 0);
        $db       = \App\Core\Database::getInstance();
        $stats    = $db->selectOne(
            "SELECT
                COUNT(*) AS total,
                SUM(status = 'delivered') AS delivered,
                SUM(status = 'failed')    AS failed,
                SUM(status = 'pending')   AS pending,
                COALESCE(SUM(segment_count), 0) AS total_segments
             FROM sms_outbox WHERE tenant_id = ?",
            [$tenantId]
        );
        return $res->json($stats ?? []);
    });
});

// ═════════════════════════════════════════════════════════════════════════════
// PHASE 11: FULL REST API
// ═════════════════════════════════════════════════════════════════════════════

$router->group(['prefix' => '/api/v1', 'middleware' => ['api_auth']], function (Router $r) {

    // ── Customer portal ───────────────────────────────────────────────────────
    $r->get ('/me',                         'Api\CustomerApiController@me');
    $r->get ('/me/invoices',                'Api\CustomerApiController@invoices');
    $r->get ('/me/payments',                'Api\CustomerApiController@payments');
    $r->get ('/me/subscriptions',           'Api\CustomerApiController@subscriptions');
    $r->get ('/me/pickup-requests',         'Api\CustomerApiController@pickupRequests');
    $r->post('/me/pickup-requests',         'Api\CustomerApiController@submitPickup');
    $r->post('/me/pay',                     'Api\CustomerApiController@initiatePayment');
    $r->get ('/me/schedule',                'Api\CustomerApiController@schedule');

    // ── Driver / collector app ────────────────────────────────────────────────
    $r->get ('/driver/schedules',           'Api\CollectionsApiController@schedules');
    $r->get ('/driver/tasks',               'Api\CollectionsApiController@myTasks');
    $r->post('/driver/tasks/{id}/complete', 'Api\CollectionsApiController@complete');
    $r->post('/driver/tasks/{id}/skip',     'Api\CollectionsApiController@skip');
    $r->post('/driver/tasks/{id}/problem',  'Api\CollectionsApiController@problem');
    $r->post('/driver/sync',                'Api\CollectionsApiController@sync');

    // ── Admin API — Customers ─────────────────────────────────────────────────
    $r->get ('/customers',                  'Api\AdminApiController@listCustomers');
    $r->post('/customers',                  'Api\AdminApiController@createCustomer');
    $r->get ('/customers/{id}',             'Api\AdminApiController@getCustomer');
    $r->put ('/customers/{id}',             'Api\AdminApiController@updateCustomer');
    $r->post('/customers/{id}',             'Api\AdminApiController@updateCustomer');   // PATCH-via-POST

    // ── Admin API — Invoices & Payments ───────────────────────────────────────
    $r->get ('/invoices',                   'Api\AdminApiController@listInvoices');
    $r->get ('/invoices/{id}',              'Api\AdminApiController@getInvoice');
    $r->post('/invoices/{id}/pay',          'Api\AdminApiController@recordPayment');
    $r->get ('/payments',                   'Api\AdminApiController@listPayments');

    // ── Admin API — Collectors ────────────────────────────────────────────────
    $r->get ('/collectors',                 'Api\AdminApiController@listCollectors');

    // ── Admin API — Waste ─────────────────────────────────────────────────────
    $r->get ('/waste-records',              'Api\AdminApiController@listWasteRecords');
    $r->post('/waste-records',              'Api\AdminApiController@createWasteRecord');

    // ── Webhook management via API ────────────────────────────────────────────
    $r->get ('/webhooks', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $db       = \App\Core\Database::getInstance();
        $webhooks = $db->select("SELECT id, name, url, events, is_active, created_at FROM webhooks WHERE tenant_id=? ORDER BY created_at DESC", [$tenantId]);
        foreach ($webhooks as &$w) { $w['events'] = json_decode($w['events'] ?? '[]', true); }
        return $res->json(['data' => $webhooks]);
    });

    $r->post('/webhooks', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $svc      = new \App\Services\WebhookService(\App\Core\Database::getInstance());
        $data     = ['name' => $req->input('name',''), 'url' => $req->input('url',''), 'events' => (array)$req->input('events',[])];
        if (!$data['name'] || !filter_var($data['url'], FILTER_VALIDATE_URL)) {
            return $res->status(422)->json(['error' => 'name and valid HTTPS url required']);
        }
        $id = $svc->create($tenantId, $data);
        return $res->status(201)->json(['id' => $id, 'message' => 'Webhook created. Secret is in tenant_secrets.']);
    });
});

// ── Public API endpoints (no auth) ───────────────────────────────────────────
// Health check already registered above in Phase 1 group.
// These are intentionally outside the auth group.
$router->get('/api/v1/health', fn($req, $res) => $res->json([
    'status'  => 'ok',
    'version' => '1',
    'time'    => date('c'),
]));

// ── IoT telemetry chart API (auth required) ───────────────────────────────────
$router->group(['prefix' => '/api/v1', 'middleware' => ['api_auth']], function (Router $r) {
    $r->get('/charts/iot/{device_id}', function ($req, $res) {
        $tenantId = $req->get('tenant')->id();
        $deviceId = (int)$req->route('device_id');
        $metric   = $req->input('metric', 'fill_level_pct');
        $hours    = min(168, max(1, (int)$req->input('hours', 24)));
        $db       = \App\Core\Database::getInstance();
        $svc      = new \App\Services\IoTService($db);
        $trend    = $svc->hourlyTrend($tenantId, $deviceId, $hours);
        return $res->json([
            'labels' => array_map(fn($r) => substr($r['hour'],11,5), $trend),
            'values' => array_map(fn($r) => round((float)($r["avg_{$metric}"] ?? $r['avg_fill_level_pct'] ?? 0), 1), $trend),
            'metric' => $metric,
        ]);
    });
});
