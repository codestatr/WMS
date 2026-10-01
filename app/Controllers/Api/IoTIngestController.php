<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\{Database, Request, Response};
use App\Services\IoTService;

/**
 * IoTIngestController — device-to-cloud telemetry and command endpoints.
 *
 * Authentication: device pre-shared key (PSK) sent as Bearer token.
 * The PSK is stored hashed (SHA-256) in iot_device_credentials.key_hash.
 * Devices identify themselves by device_id in the payload or URL.
 *
 * Alternative: HMAC-SHA256 request signing.
 * Header: X-WMS-Device-Sig: sha256=<hex(hmac(secret, raw_body))>
 * Fall back to Bearer PSK if signature header absent.
 *
 * [VERIFY] auth strategy with hardware vendor before deploying devices.
 *
 * Rate limit: max 60 telemetry posts per device per minute.
 * Payload size: max 64 KB per request.
 *
 * Routes (registered in api.php, no api_auth middleware — own auth):
 *   POST /api/iot/v1/telemetry
 *   GET  /api/iot/v1/commands
 *   POST /api/iot/v1/commands/{id}/ack
 */
class IoTIngestController
{
    // ── Telemetry ingest ──────────────────────────────────────────────────────

    public function telemetry(Request $request, Response $response): Response
    {
        // Payload size guard
        $raw = file_get_contents('php://input');
        if (strlen((string)$raw) > 65536) {
            return $response->status(413)->json(['error' => 'payload_too_large']);
        }

        $db     = Database::getInstance();
        $device = $this->authenticateDevice($request, $db);

        if (!$device) {
            return $response->status(401)->json(['error' => 'device_auth_failed']);
        }

        // Check feature flag
        if (!$this->iotEnabled($device['tenant_id'], $db)) {
            return $response->status(404)->json(['error' => 'iot_not_enabled']);
        }

        // Parse payload — accept single reading or batch array
        $body    = $request->json();
        $batch   = isset($body[0]) && is_array($body[0]) ? $body : [$body];

        if (count($batch) > 100) {
            return $response->status(422)->json(['error' => 'max_100_readings_per_request']);
        }

        $svc     = new IoTService($db);
        $results = [];

        foreach ($batch as $reading) {
            try {
                $result = $svc->ingestReading($device, $reading);
                $results[] = ['ok' => true, 'ts' => $result['ts']];
            } catch (\Throwable $e) {
                // Log to dead_letter — do not fail entire batch
                $svc->deadLetter($device, $reading, $e->getMessage());
                $results[] = ['ok' => false, 'error' => 'processing_error'];
            }
        }

        // Update last_seen
        $db->statement(
            "UPDATE iot_devices SET last_seen_at=NOW(), updated_at=NOW() WHERE id=?",
            [$device['id']]
        );

        return $response->status(202)->json([
            'accepted' => count(array_filter($results, fn($r) => $r['ok'])),
            'rejected' => count(array_filter($results, fn($r) => !$r['ok'])),
        ]);
    }

    // ── Commands poll ─────────────────────────────────────────────────────────

    public function commands(Request $request, Response $response): Response
    {
        $db     = Database::getInstance();
        $device = $this->authenticateDevice($request, $db);

        if (!$device) {
            return $response->status(401)->json(['error' => 'device_auth_failed']);
        }

        if (!$this->iotEnabled($device['tenant_id'], $db)) {
            return $response->status(404)->json(['error' => 'iot_not_enabled']);
        }

        // Return pending commands for this device
        $commands = $db->select(
            "SELECT id, command_type, payload, created_at
             FROM iot_commands
             WHERE device_id=? AND tenant_id=? AND status='pending'
             ORDER BY created_at ASC LIMIT 10",
            [$device['id'], $device['tenant_id']]
        );

        // Mark as delivered
        if (!empty($commands)) {
            $ids = implode(',', array_map('intval', array_column($commands, 'id')));
            $db->statement(
                "UPDATE iot_commands SET status='delivered', delivered_at=NOW()
                 WHERE id IN ({$ids})"
            );
        }

        // Update last_seen
        $db->statement(
            "UPDATE iot_devices SET last_seen_at=NOW(), updated_at=NOW() WHERE id=?",
            [$device['id']]
        );

        return $response->json(['commands' => $commands]);
    }

    // ── Command acknowledgement ───────────────────────────────────────────────

    public function ackCommand(Request $request, Response $response): Response
    {
        $db     = Database::getInstance();
        $device = $this->authenticateDevice($request, $db);

        if (!$device) {
            return $response->status(401)->json(['error' => 'device_auth_failed']);
        }

        $commandId = (int)$request->route('id');
        $status    = $request->input('status', 'completed'); // 'completed' | 'failed'
        $result    = mb_substr(trim((string)$request->input('result', '')), 0, 1000);

        if (!in_array($status, ['completed','failed'], true)) {
            $status = 'completed';
        }

        $db->statement(
            "UPDATE iot_commands
             SET status=?, result_payload=?, acked_at=NOW()
             WHERE id=? AND device_id=? AND tenant_id=?",
            [$status, $result ?: null, $commandId, $device['id'], $device['tenant_id']]
        );

        return $response->json(['acked' => true]);
    }

    // ── Device authentication ─────────────────────────────────────────────────

    /**
     * Authenticate the device from Bearer token (PSK) or HMAC signature.
     * Returns device row or null.
     */
    private function authenticateDevice(Request $request, Database $db): ?array
    {
        // Strategy 1: HMAC-SHA256 signature
        $sig = $request->header('X-WMS-Device-Sig');
        if ($sig && str_starts_with((string)$sig, 'sha256=')) {
            $hex  = substr((string)$sig, 7);
            $body = (string)(file_get_contents('php://input') ?: '');
            return $this->authBySignature($hex, $body, $db);
        }

        // Strategy 2: Bearer PSK
        $token = $request->bearerToken();
        if (!$token) return null;

        $hash = hash('sha256', $token);
        return $db->selectOne(
            "SELECT d.*, dc.key_hash
             FROM iot_devices d
             JOIN iot_device_credentials dc ON dc.device_id = d.id
             WHERE dc.key_hash=? AND d.status='active' AND d.deleted_at IS NULL
             LIMIT 1",
            [$hash]
        );
    }

    private function authBySignature(string $hex, string $body, Database $db): ?array
    {
        // Try each active device's secret — only feasible with device_id hint in payload
        // [VERIFY] preferred approach with hardware vendor
        $deviceId = null;
        $payload  = json_decode($body, true);
        if (is_array($payload)) {
            $deviceId = $payload['device_id'] ?? ($payload[0]['device_id'] ?? null);
        }

        if (!$deviceId) return null;

        $device = $db->selectOne(
            "SELECT d.*, dc.secret_hash
             FROM iot_devices d
             JOIN iot_device_credentials dc ON dc.device_id = d.id
             WHERE d.device_uid=? AND d.status='active' AND d.deleted_at IS NULL LIMIT 1",
            [(string)$deviceId]
        );

        if (!$device || empty($device['secret_hash'])) return null;

        $expected = hash_hmac('sha256', $body, $device['secret_hash']);
        return hash_equals($expected, $hex) ? $device : null;
    }

    private function iotEnabled(int $tenantId, Database $db): bool
    {
        return boolish(
            $db->scalar(
                "SELECT enabled FROM feature_flags
                 WHERE (tenant_id=? OR tenant_id IS NULL) AND flag='iot_enabled'
                 ORDER BY tenant_id DESC LIMIT 1",
                [$tenantId]
            ),
            false
        );
    }
}
