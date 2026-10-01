<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session};
use App\Services\WebhookService;

/**
 * WebhookController — admin management of webhook subscriptions.
 *
 * Permissions:
 *   webhooks:manage (checked via api_tokens.view for read, api_tokens.manage for write)
 */
class WebhookController
{
    private function svc(): WebhookService
    {
        return new WebhookService(Database::getInstance());
    }

    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();

        $webhooks = $db->select(
            "SELECT w.*,
                    (SELECT COUNT(*) FROM webhook_deliveries WHERE webhook_id=w.id) AS total_deliveries,
                    (SELECT COUNT(*) FROM webhook_deliveries WHERE webhook_id=w.id AND status='failed') AS failed_count
             FROM webhooks w WHERE w.tenant_id=? ORDER BY w.created_at DESC",
            [$tenantId]
        );

        foreach ($webhooks as &$w) {
            $w['events_arr'] = json_decode($w['events'] ?? '[]', true) ?? [];
        }
        unset($w);

        return $this->view($response, $request, 'admin/webhooks/index', [
            'title'    => 'Webhooks',
            'webhooks' => $webhooks,
            'events'   => WebhookService::EVENTS,
            'newSecret' => Session::flash('new_secret'),
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.manage');
        $tenantId = $request->get('tenant')->id();

        $name    = trim((string)$request->input('name', ''));
        $url     = trim((string)$request->input('url', ''));
        $events  = (array)$request->input('events', []);
        $timeout = (int)$request->input('timeout_seconds', 10);

        if (!$name || !filter_var($url, FILTER_VALIDATE_URL)) {
            Session::flash('error', 'Name and a valid HTTPS URL are required.');
            return $response->redirect('/webhooks');
        }
        if (!str_starts_with($url, 'https://')) {
            Session::flash('error', 'Webhook URL must use HTTPS.');
            return $response->redirect('/webhooks');
        }

        $this->svc()->create($tenantId, compact('name', 'url', 'events', 'timeout'));
        Session::flash('success', 'Webhook created. The signing secret is shown in the row — copy it now.');
        return $response->redirect('/webhooks');
    }

    public function update(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');

        $data = [
            'name'             => trim((string)$request->input('name', '')),
            'url'              => trim((string)$request->input('url', '')),
            'events'           => (array)$request->input('events', []),
            'is_active'        => $request->bool('is_active', false),
            'timeout_seconds'  => (int)$request->input('timeout_seconds', 10),
        ];

        $this->svc()->update($id, $tenantId, $data);
        Session::flash('success', 'Webhook updated.');
        return $response->redirect('/webhooks');
    }

    public function rotateSecret(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.manage');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');

        $newSecret = $this->svc()->rotateSecret($id, $tenantId);
        Session::flash('new_secret', $newSecret);
        Session::flash('success', 'Secret rotated. Copy the new secret — it will not be shown again.');
        return $response->redirect('/webhooks');
    }

    public function destroy(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.manage');
        Database::getInstance()->statement(
            "DELETE FROM webhooks WHERE id=? AND tenant_id=?",
            [(int)$request->route('id'), $request->get('tenant')->id()]
        );
        Session::flash('success', 'Webhook deleted.');
        return $response->redirect('/webhooks');
    }

    public function deliveries(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.view');
        $tenantId = $request->get('tenant')->id();
        $id       = (int)$request->route('id');
        $db       = Database::getInstance();

        $webhook  = $db->selectOne("SELECT * FROM webhooks WHERE id=? AND tenant_id=? LIMIT 1", [$id, $tenantId]);
        if (!$webhook) return $response->status(404)->view('errors/404');

        $webhook['events_arr'] = json_decode($webhook['events'] ?? '[]', true) ?? [];
        $log = $this->svc()->deliveryLog($id, $tenantId, 100);

        if ($request->expectsJson()) return $response->json($log);

        return $this->view($response, $request, 'admin/webhooks/deliveries', [
            'title'   => 'Delivery Log — ' . $webhook['name'],
            'webhook' => $webhook,
            'log'     => $log,
            'events'  => WebhookService::EVENTS,
        ]);
    }

    public function retryDelivery(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('api_tokens.manage');
        $tenantId   = $request->get('tenant')->id();
        $deliveryId = (int)$request->route('delivery_id');
        $webhookId  = (int)$request->route('id');

        $ok = $this->svc()->retryDelivery($deliveryId, $tenantId);
        Session::flash($ok ? 'success' : 'error', $ok ? 'Retried and delivered.' : 'Retry failed.');
        return $response->redirect("/webhooks/{$webhookId}/deliveries");
    }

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
