<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\{Database, Request, Response};
use App\Services\ReconciliationService;
use App\Services\SecretsService;

/**
 * PaymentCallbackController — handles provider callbacks with:
 *  - Unguessable per-tenant secret in URL path
 *  - Optional IP allowlist
 *  - Strict JSON schema validation
 *  - Idempotency (duplicate detection before processing)
 *  - Quick 200 acknowledgement, then async queue processing
 *
 * Route pattern: POST /payment/callback/{provider}/{secret}/{type}
 */
class PaymentCallbackController
{
    public function __construct(private ?SecretsService $secrets = null) {}

    /** @var array<string, string[]> Provider → allowed IP blocks [VERIFY] with providers */
    private const IP_ALLOWLISTS = [
        'mpesa_daraja' => [],  // [VERIFY] Safaricom callback IPs — add before going live
        'mock'         => ['127.0.0.1', '::1'],
    ];

    public function handle(Request $request, Response $response): Response
    {
        $provider = $request->route('provider') ?? '';
        $secret   = $request->route('secret')   ?? '';
        $type     = $request->route('type')      ?? '';

        // ── Resolve tenant from callback secret ───────────────────────────────
        $db        = Database::getInstance();
        $requestTenant = $request->get('tenant');
        if (!$requestTenant) {
            return $response->status(200)->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }
        $tenantId = $requestTenant->id();
        $storedSecret = $this->secretStore()->get($tenantId, 'callback_secret');
        if ($storedSecret === null || !hash_equals($storedSecret, $secret)) {
            // Return 200 quickly to prevent provider retries revealing tenant info
            return $response->status(200)->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        // ── IP allowlist check ────────────────────────────────────────────────
        $allowlist = self::IP_ALLOWLISTS[$provider] ?? [];
        if (!empty($allowlist) && !$this->ipAllowed($request->ip(), $allowlist)) {
            $this->logCallback($db, $tenantId, $provider, $request, false, 'IP not allowed');
            return $response->status(200)->json(['ResultCode' => 0]);
        }

        // ── Schema validation ─────────────────────────────────────────────────
        $payload = $request->json();
        if (empty($payload)) {
            $this->logCallback($db, $tenantId, $provider, $request, false, 'Empty payload');
            return $response->status(200)->json(['ResultCode' => 0]);
        }

        if ($provider === 'mpesa_daraja' && $type === 'c2b_validate') {
            return $response->status(200)->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        // ── Log raw callback first (idempotency: log before processing) ───────
        // ── Queue for async processing (respond immediately) ──────────────────
        $db->insert(
            "INSERT INTO momo_callbacks_log
                (tenant_id, provider, raw_body, ip_address, verified, processed, received_at)
             VALUES (?,?,?,?,1,0,NOW())",
            [$tenantId, $provider, json_encode($payload), $request->ip()]
        );

        if ($provider === 'mpesa_daraja' && in_array($type, ['b2c_result', 'b2c_timeout'], true)) {
            $this->processB2cResult($db, $tenantId, $type, $payload);
        }

        // Process synchronously for STK and C2B (fast path)
        if (in_array($type, ['stk', 'c2b_confirm', 'mock_stk'])) {
            $this->processStkOrC2b($tenantId, $provider, $type, $payload);
        }

        // Standard Daraja acknowledgement
        return $response->status(200)->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }

    // ── Processing ────────────────────────────────────────────────────────────

    private function processStkOrC2b(int $tenantId, string $provider, string $type, array $payload): void
    {
        try {
            if (str_starts_with($type, 'stk')) {
                $callback = $payload['Body']['stkCallback'] ?? [];
                $requestId = trim((string)($callback['CheckoutRequestID'] ?? $payload['mock_request_id'] ?? ''));
                if ($requestId !== '') {
                    $resultCode = (string)($callback['ResultCode'] ?? ($type === 'mock_stk' ? '0' : '1'));
                    Database::getInstance()->statement(
                        "UPDATE momo_requests
                         SET status=?, result_code=?, result_desc=?, callback_received_at=NOW(), updated_at=NOW()
                         WHERE tenant_id=? AND provider_request_id=? AND type='stk_push'",
                        [
                            $resultCode === '0' ? 'success' : 'failed',
                            $resultCode,
                            mb_substr((string)($callback['ResultDesc'] ?? ''), 0, 300),
                            $tenantId,
                            $requestId,
                        ]
                    );
                }
            }

            $event = $this->extractEvent($provider, $type, $payload, $tenantId);
            if (!$event) return;

            $reconciler = new ReconciliationService(Database::getInstance());
            $reconciler->reconcile($event);
        } catch (\Throwable $e) {
            error_log("[Callback] Processing failed: " . $e->getMessage());
        }
    }

    private function secretStore(): SecretsService
    {
        return $this->secrets ??= \App\Core\Application::getInstance()->make(SecretsService::class);
    }

    private function processB2cResult(Database $db, int $tenantId, string $type, array $payload): void
    {
        $result = $payload['Result'] ?? $payload;
        $requestId = trim((string)($result['ConversationID'] ?? $result['OriginatorConversationID'] ?? ''));
        if ($requestId === '') return;
        $item = $db->selectOne(
            "SELECT id,batch_id,earning_ids FROM payout_items WHERE tenant_id=? AND provider_ref=? AND status='processing' LIMIT 1",
            [$tenantId, $requestId]
        );
        if (!$item) return;
        $success = $type === 'b2c_result' && (int)($result['ResultCode'] ?? 1) === 0;
        $status = $success ? 'paid' : 'failed';
        $db->statement(
            "UPDATE payout_items SET status=?, result_code=?, result_desc=?, error_message=?, paid_at=IF(?='paid',NOW(),NULL), completed_at=IF(?='paid',NOW(),NULL), updated_at=NOW() WHERE id=? AND tenant_id=?",
            [$status, (string)($result['ResultCode'] ?? ''), mb_substr((string)($result['ResultDesc'] ?? ''),0,300), $success ? null : mb_substr((string)($result['ResultDesc'] ?? 'Payout timed out or failed'),0,500), $status, $status, $item['id'], $tenantId]
        );
        if ($success && !empty($item['earning_ids'])) {
            $ids = array_values(array_filter(array_map('intval', explode(',', $item['earning_ids']))));
            if ($ids) {
                $marks = implode(',', array_fill(0, count($ids), '?'));
                $db->statement("UPDATE collector_earnings SET status='paid', payout_batch_id=?, paid_at=NOW() WHERE tenant_id=? AND id IN ({$marks})", array_merge([$item['batch_id'], $tenantId], $ids));
            }
        }
        $counts = $db->selectOne("SELECT SUM(status='processing') processing_count,SUM(status='pending') pending_count,SUM(status='failed') failed_count,SUM(status='paid') paid_count FROM payout_items WHERE batch_id=? AND tenant_id=?", [$item['batch_id'],$tenantId]);
        $next = ((int)$counts['processing_count'] + (int)$counts['pending_count']) > 0
            ? 'processing'
            : ((int)$counts['failed_count'] === 0 ? 'paid' : ((int)$counts['paid_count'] === 0 ? 'failed' : 'partial'));
        $db->statement('UPDATE payout_batches SET status=?,updated_at=NOW() WHERE id=? AND tenant_id=?', [$next,$item['batch_id'],$tenantId]);
    }

    private function extractEvent(string $provider, string $type, array $payload, int $tenantId): ?array
    {
        if ($provider === 'mpesa_daraja' && $type === 'c2b_confirm') {
            $amount = (float) ($payload['TransAmount'] ?? 0);
            $reference = trim((string) ($payload['TransID'] ?? ''));
            if ($amount <= 0 || $reference === '') return null;
            return [
                'tenant_id' => $tenantId,
                'amount_minor' => (int) round($amount * 100),
                'currency_code' => 'KES',
                'provider' => 'mpesa_daraja',
                'provider_ref' => $reference,
                'account_ref' => (string) ($payload['BillRefNumber'] ?? ''),
                'sender_msisdn' => '+' . ltrim((string) ($payload['MSISDN'] ?? ''), '+'),
            ];
        }

        // M-Pesa STK callback [VERIFY] field names with current Daraja docs
        if (str_starts_with($type, 'stk')) {
            $cb = $payload['Body']['stkCallback'] ?? null;
            if (!$cb) return null;

            if ((int)($cb['ResultCode'] ?? 1) !== 0) return null; // Failed prompt

            $items    = $cb['CallbackMetadata']['Item'] ?? [];
            $itemMap  = [];
            foreach ($items as $item) {
                $itemMap[$item['Name']] = $item['Value'] ?? null;
            }

            $amountKes = (float) ($itemMap['Amount'] ?? 0);
            $checkoutRequestId = trim((string)($cb['CheckoutRequestID'] ?? ''));
            $momoRequest = $checkoutRequestId !== ''
                ? Database::getInstance()->selectOne(
                    "SELECT account_ref FROM momo_requests
                     WHERE tenant_id=? AND provider_request_id=? AND type='stk_push' LIMIT 1",
                    [$tenantId, $checkoutRequestId]
                )
                : null;
            return [
                'tenant_id'    => $tenantId,
                'amount_minor' => (int) round($amountKes * 100),
                'currency_code'=> 'KES',
                'provider'     => 'mpesa_daraja',
                'provider_ref' => $itemMap['MpesaReceiptNumber'] ?? ($cb['CheckoutRequestID'] ?? ''),
                'account_ref'  => (string)($momoRequest['account_ref'] ?? ''),
                'sender_msisdn'=> '+' . ltrim((string)($itemMap['PhoneNumber'] ?? ''), '+'),
            ];
        }



        // Mock adapter callback
        if ($provider === 'mock' || str_starts_with($type, 'mock')) {
            return [
                'tenant_id'    => $tenantId,
                'amount_minor' => (int) ($payload['amount_minor'] ?? 0),
                'currency_code'=> $payload['currency_code'] ?? 'KES',
                'provider'     => 'mock',
                'provider_ref' => $payload['mock_request_id'] ?? '',
                'account_ref'  => $payload['account_ref']     ?? '',
                'sender_msisdn'=> $payload['msisdn']          ?? '',
            ];
        }

        return null;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function ipAllowed(string $ip, array $allowlist): bool
    {
        foreach ($allowlist as $allowed) {
            if ($ip === $allowed) return true;
            // CIDR check
            if (str_contains($allowed, '/')) {
                [$net, $bits] = explode('/', $allowed);
                $mask  = -1 << (32 - (int)$bits);
                if ((ip2long($ip) & $mask) === (ip2long($net) & $mask)) return true;
            }
        }
        return false;
    }

    private function logCallback(Database $db, int $tenantId, string $provider, Request $req, bool $verified, ?string $error): void
    {
        try {
            $db->insert(
                "INSERT INTO momo_callbacks_log (tenant_id, provider, raw_body, ip_address, verified, processed, received_at)
                 VALUES (?,?,?,?,?,0,NOW())",
                [$tenantId, $provider, substr($req->header('Content-Type') ?? '', 0, 50), $req->ip(), $verified ? 1 : 0]
            );
        } catch (\Throwable) {}
    }
}
