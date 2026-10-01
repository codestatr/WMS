<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Adapters\Sms\{AfricasTalkingSmsAdapter, SmsProviderInterface};
use App\Core\{Database, Request, Response};
use App\Services\{SmsKeywordRouter, ReconciliationService};

/**
 * SmsController — handles inbound SMS and delivery report callbacks.
 *
 * Routes:
 *   POST /sms/inbound/{provider}/{secret}    — Inbound MO message (keyword routing)
 *   POST /sms/delivery/{provider}/{secret}   — Delivery report callback
 */
class SmsController
{
    // ── Inbound MO SMS ────────────────────────────────────────────────────────

    public function inbound(Request $request, Response $response): Response
    {
        $provider = $request->route('provider') ?? 'africas_talking';
        $secret   = $request->route('secret')   ?? '';

        $db       = Database::getInstance();
        $tenantId = $this->resolveTenant($db, $secret);

        if (!$tenantId) {
            return $response->status(200)->text('OK'); // Always 200 to silence provider retries
        }

        $adapter = $this->resolveAdapter($provider, $tenantId, $db);
        $payload = array_merge($_POST, $request->json());
        $parsed  = $adapter->parseInbound($payload);

        $msisdn  = $parsed['msisdn'];
        $body    = $parsed['body'];

        // Log to sms_inbox
        $db->insert(
            "INSERT INTO sms_inbox (tenant_id, msisdn, body, provider, keyword, processed, received_at)
             VALUES (?,?,?,?,?,0,NOW())",
            [$tenantId, $msisdn, $body, $provider, $parsed['keyword'] ?? '']
        );

        // Route keyword
        $router = new SmsKeywordRouter($db);
        $routed = $router->route($tenantId, $msisdn, $body);
        $reply  = $router->execute($tenantId, $msisdn, $routed);

        // Mark processed
        $db->statement(
            "UPDATE sms_inbox SET processed = 1 WHERE tenant_id = ? AND msisdn = ? AND body = ? AND processed = 0 ORDER BY received_at DESC LIMIT 1",
            [$tenantId, $msisdn, $body]
        );

        // Queue reply if any
        if ($reply) {
            $db->insert(
                "INSERT INTO notification_queue
                    (tenant_id, channel, recipient, locale, subject, body, status, reference_type, reference_id, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,'pending','sms_reply',0,NOW(),NOW())",
                [$tenantId, 'sms', $msisdn, $routed['locale'], '', $reply]
            );
        }

        return $response->status(200)->text('OK');
    }

    // ── Delivery reports ──────────────────────────────────────────────────────

    public function delivery(Request $request, Response $response): Response
    {
        $provider = $request->route('provider') ?? 'africas_talking';
        $secret   = $request->route('secret')   ?? '';

        $db       = Database::getInstance();
        $tenantId = $this->resolveTenant($db, $secret);

        if (!$tenantId) {
            return $response->status(200)->text('OK');
        }

        $adapter = $this->resolveAdapter($provider, $tenantId, $db);
        $payload = array_merge($_POST, $request->json());
        $parsed  = $adapter->parseDeliveryReport($payload);

        $provRef = $parsed['provider_ref'];
        $status  = $parsed['status'];

        if ($provRef) {
            // Update sms_outbox status
            $db->statement(
                "UPDATE sms_outbox SET status = ?, delivered_at = IF(? = 'delivered', NOW(), delivered_at), updated_at = NOW()
                 WHERE provider_ref = ? AND tenant_id = ?",
                [$status, $status, $provRef, $tenantId]
            );

            // Log delivery report
            $outbox = $db->selectOne("SELECT id FROM sms_outbox WHERE provider_ref = ? AND tenant_id = ? LIMIT 1", [$provRef, $tenantId]);
            $db->insert(
                "INSERT INTO sms_delivery_reports (tenant_id, outbox_id, provider_ref, status, received_at, raw_payload)
                 VALUES (?,?,?,?,NOW(),?)",
                [$tenantId, $outbox['id'] ?? null, $provRef, $status, json_encode($parsed['raw'])]
            );
        }

        return $response->status(200)->text('OK');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function resolveTenant(Database $db, string $secret): ?int
    {
        if ($secret) {
            $row = $db->selectOne(
                "SELECT ts.tenant_id FROM tenant_settings ts JOIN tenants t ON t.id = ts.tenant_id
                 WHERE ts.key = 'sms_callback_secret' AND ts.value = ? AND t.status = 'active' LIMIT 1",
                [$secret]
            );
            if ($row) return (int) $row['tenant_id'];
        }
        $row = $db->selectOne("SELECT id FROM tenants WHERE status = 'active' AND deleted_at IS NULL ORDER BY id LIMIT 1", []);
        return $row ? (int) $row['id'] : null;
    }

    private function resolveAdapter(string $provider, int $tenantId, Database $db): SmsProviderInterface
    {
        // Load credentials from tenant_settings
        $apiKey   = $db->scalar("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'sms_api_key' LIMIT 1", [$tenantId]) ?? '';
        $username = $db->scalar("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'sms_username' LIMIT 1", [$tenantId]) ?? 'sandbox';
        $isProd   = $db->scalar("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'sms_env' LIMIT 1", [$tenantId]) === 'production';

        return match ($provider) {
            'africas_talking', 'at' => new AfricasTalkingSmsAdapter($apiKey, $username, $isProd),
            default => new \App\Adapters\Sms\GenericHttpSmsAdapter(''),
        };
    }
}
