<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, Logger};

/**
 * WebhookService — sign, queue, and deliver webhook events.
 *
 * Delivery lifecycle:
 *   pending → delivering → delivered | failed
 *
 * Retry back-off: 1m, 5m, 30m, 2h, 6h, 24h (max 6 attempts).
 * Signature: HMAC-SHA256 of the raw JSON body, using the webhook's secret.
 * Header sent: X-WMS-Signature: sha256=<hex>
 *
 * dispatch() queues the webhook immediately (synchronous DB write).
 * deliverPending() is called from a cron job (Phase 14) — NOT from HTTP request.
 */
class WebhookService
{
    private const MAX_ATTEMPTS = 6;
    private const BACKOFF_SECONDS = [60, 300, 1800, 7200, 21600, 86400];

    public function __construct(
        private Database $db,
        private ?Logger  $logger = null
    ) {
        $this->logger ??= Logger::getInstance();
    }

    // ── Available events ──────────────────────────────────────────────────────

    public const EVENTS = [
        'payment.received'        => 'Payment received from customer',
        'invoice.created'         => 'New invoice generated',
        'invoice.overdue'         => 'Invoice became overdue',
        'collection.completed'    => 'Collection task completed',
        'collection.missed'       => 'Collection task missed',
        'pickup.requested'        => 'Customer submitted pickup request',
        'pickup.scheduled'        => 'Pickup request scheduled',
        'customer.registered'     => 'New customer registered',
        'subscription.cancelled'  => 'Subscription cancelled',
        'dumping.reported'        => 'Illegal dumping report submitted',
        'ticket.opened'           => 'Support ticket opened',
        'ticket.resolved'         => 'Support ticket resolved',
    ];

    // ── Dispatch ──────────────────────────────────────────────────────────────

    /**
     * Queue a webhook event for all active subscriptions matching this event.
     * Called synchronously from business logic (non-blocking; queued to DB).
     */
    public function dispatch(int $tenantId, string $event, array $payload): void
    {
        $subscribers = $this->db->select(
            "SELECT * FROM webhooks
             WHERE tenant_id=? AND is_active=1
               AND (events IS NULL OR JSON_CONTAINS(events, ?, '$'))",
            [$tenantId, json_encode($event)]
        );

        if (empty($subscribers)) return;

        $body = json_encode([
            'event'      => $event,
            'tenant_id'  => $tenantId,
            'occurred_at'=> date('c'),
            'data'       => $payload,
        ], JSON_UNESCAPED_UNICODE);

        foreach ($subscribers as $webhook) {
            $signature = $this->sign($body, (string)$webhook['secret']);

            $this->db->insert(
                "INSERT INTO webhook_deliveries
                    (tenant_id, webhook_id, event, payload, signature,
                     status, attempts, created_at, next_attempt_at)
                 VALUES (?,?,?,?,?,'pending',0,NOW(),NOW())",
                [$tenantId, $webhook['id'], $event, $body, $signature]
            );
        }
    }

    // ── Delivery runner ───────────────────────────────────────────────────────

    /**
     * Deliver all pending webhook deliveries.
     * Call from cron; returns stats.
     *
     * @return array{delivered: int, failed: int}
     */
    public function deliverPending(int $tenantId, int $batchSize = 50): array
    {
        $pending = $this->db->select(
            "SELECT wd.*, w.url, w.secret, w.timeout_seconds
             FROM webhook_deliveries wd
             JOIN webhooks w ON w.id = wd.webhook_id
             WHERE wd.tenant_id=? AND wd.status='pending'
               AND wd.next_attempt_at <= NOW()
               AND wd.attempts < ?
             ORDER BY wd.created_at ASC LIMIT ?",
            [$tenantId, self::MAX_ATTEMPTS, $batchSize]
        );

        $delivered = 0;
        $failed    = 0;

        foreach ($pending as $delivery) {
            if ($this->deliver($delivery)) {
                $delivered++;
            } else {
                $failed++;
            }
        }

        return compact('delivered', 'failed');
    }

    /**
     * Manually retry a failed delivery.
     */
    public function retryDelivery(int $deliveryId, int $tenantId): bool
    {
        $delivery = $this->db->selectOne(
            "SELECT wd.*, w.url, w.secret, w.timeout_seconds
             FROM webhook_deliveries wd JOIN webhooks w ON w.id=wd.webhook_id
             WHERE wd.id=? AND wd.tenant_id=? LIMIT 1",
            [$deliveryId, $tenantId]
        );
        if (!$delivery) return false;

        $this->db->statement(
            "UPDATE webhook_deliveries SET status='pending', next_attempt_at=NOW() WHERE id=?",
            [$deliveryId]
        );
        $delivery['status'] = 'pending';
        return $this->deliver($delivery);
    }

    // ── Webhook CRUD ──────────────────────────────────────────────────────────

    public function create(int $tenantId, array $data): int
    {
        $secret = 'whsec_' . bin2hex(random_bytes(24));

        return $this->db->insert(
            "INSERT INTO webhooks
                (tenant_id, name, url, secret, events, is_active, timeout_seconds, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,NOW(),NOW())",
            [
                $tenantId,
                mb_substr($data['name'], 0, 150),
                mb_substr($data['url'],  0, 500),
                $secret,
                json_encode((array)($data['events'] ?? [])),
                boolish($data['is_active'] ?? true, true) ? 1 : 0,
                min(30, max(5, (int)($data['timeout_seconds'] ?? 10))),
            ]
        );
    }

    public function update(int $id, int $tenantId, array $data): void
    {
        $this->db->statement(
            "UPDATE webhooks
             SET name=?, url=?, events=?, is_active=?, timeout_seconds=?, updated_at=NOW()
             WHERE id=? AND tenant_id=?",
            [
                mb_substr($data['name'], 0, 150),
                mb_substr($data['url'],  0, 500),
                json_encode((array)($data['events'] ?? [])),
                boolish($data['is_active'] ?? true, true) ? 1 : 0,
                min(30, max(5, (int)($data['timeout_seconds'] ?? 10))),
                $id, $tenantId,
            ]
        );
    }

    public function rotateSecret(int $id, int $tenantId): string
    {
        $secret = 'whsec_' . bin2hex(random_bytes(24));
        $this->db->statement(
            "UPDATE webhooks SET secret=?, updated_at=NOW() WHERE id=? AND tenant_id=?",
            [$secret, $id, $tenantId]
        );
        return $secret;
    }

    public function deliveryLog(int $webhookId, int $tenantId, int $limit = 50): array
    {
        return $this->db->select(
            "SELECT id, event, status, attempts, response_code, response_body,
                    created_at, delivered_at, error_message
             FROM webhook_deliveries
             WHERE webhook_id=? AND tenant_id=?
             ORDER BY created_at DESC LIMIT ?",
            [$webhookId, $tenantId, $limit]
        );
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function deliver(array $delivery): bool
    {
        $this->db->statement(
            "UPDATE webhook_deliveries SET status='delivering', attempts=attempts+1, updated_at=NOW() WHERE id=?",
            [$delivery['id']]
        );

        $timeout = max(5, min(30, (int)($delivery['timeout_seconds'] ?? 10)));
        $code    = null;
        $body    = '';
        $error   = null;

        try {
            $ctx = stream_context_create([
                'http' => [
                    'method'        => 'POST',
                    'header'        => implode("\r\n", [
                        'Content-Type: application/json',
                        'User-Agent: WMS-Webhooks/1.0',
                        'X-WMS-Signature: sha256=' . $delivery['signature'],
                        'X-WMS-Event: '   . $delivery['event'],
                    ]),
                    'content'       => $delivery['payload'],
                    'timeout'       => $timeout,
                    'ignore_errors' => true,
                ],
                'ssl' => ['verify_peer' => true],
            ]);

            $raw       = @file_get_contents($delivery['url'], false, $ctx);
            $hdrs      = $http_response_header ?? [];
            $code      = $this->parseStatusCode($hdrs);
            $body      = mb_substr((string)$raw, 0, 2000);
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 500);
        }

        $success = $code !== null && $code >= 200 && $code < 300;

        if ($success) {
            $this->db->statement(
                "UPDATE webhook_deliveries
                 SET status='delivered', response_code=?, response_body=?,
                     delivered_at=NOW(), updated_at=NOW()
                 WHERE id=?",
                [$code, $body, $delivery['id']]
            );
        } else {
            $attempts   = (int)$delivery['attempts'];
            $nextOffset = self::BACKOFF_SECONDS[$attempts] ?? 86400;
            $nextAt     = date('Y-m-d H:i:s', time() + $nextOffset);
            $isFinal    = $attempts >= self::MAX_ATTEMPTS - 1;

            $this->db->statement(
                "UPDATE webhook_deliveries
                 SET status=?, response_code=?, response_body=?, error_message=?,
                     next_attempt_at=?, updated_at=NOW()
                 WHERE id=?",
                [
                    $isFinal ? 'failed' : 'pending',
                    $code, $body,
                    $error ?? ('HTTP ' . ($code ?? 0)),
                    $nextAt,
                    $delivery['id'],
                ]
            );
        }

        return $success;
    }

    private function sign(string $body, string $secret): string
    {
        return hash_hmac('sha256', $body, $secret);
    }

    private function parseStatusCode(array $headers): ?int
    {
        foreach ($headers as $h) {
            if (preg_match('/HTTP\/\S+\s+(\d{3})/', $h, $m)) {
                return (int)$m[1];
            }
        }
        return null;
    }
}
