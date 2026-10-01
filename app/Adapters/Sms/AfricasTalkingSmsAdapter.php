<?php

declare(strict_types=1);

namespace App\Adapters\Sms;

use App\Services\SmsEncodingService;

/**
 * AfricasTalkingSmsAdapter
 *
 * Sends SMS via the Africa's Talking API.
 *
 * [VERIFY] All endpoint URLs, field names, response codes, and delivery report
 * field names against current AT SMS API documentation before go-live.
 * https://developers.africastalking.com/docs/sms/sending
 *
 * Credentials (API key, username) are injected via constructor.
 * NEVER log the API key.
 */
class AfricasTalkingSmsAdapter implements SmsProviderInterface
{
    // [VERIFY] endpoint URLs with current AT documentation
    private const SANDBOX_URL    = 'https://api.sandbox.africastalking.com/version1/messaging';
    private const PRODUCTION_URL = 'https://api.africastalking.com/version1/messaging';
    private const BULK_URL_SANDBOX    = 'https://api.sandbox.africastalking.com/version1/messaging/bulk';
    private const BULK_URL_PRODUCTION = 'https://api.africastalking.com/version1/messaging/bulk';

    public function __construct(
        private string $apiKey,
        private string $username,
        private bool   $isProduction = false
    ) {}

    // ── Send ──────────────────────────────────────────────────────────────────

    public function send(string $msisdn, string $message, ?string $senderId = null): array
    {
        $encoding = SmsEncodingService::detect($message);
        $segments = SmsEncodingService::segmentCount($message);

        $params = [
            'username' => $this->username,
            'to'       => $msisdn,
            'message'  => $message,
        ];
        if ($senderId) {
            $params['from'] = $senderId;
        }

        $resp = $this->post($this->sendUrl(), $params);

        // [VERIFY] AT response schema: SMSMessageData.Recipients[0].status / messageId
        $recipient = $resp['SMSMessageData']['Recipients'][0] ?? null;
        $provRef   = $recipient['messageId']  ?? null;
        $status    = strtolower($recipient['status'] ?? 'unknown');
        $success   = in_array($status, ['success', 'sent'], true);

        return [
            'success'      => $success,
            'provider_ref' => $provRef,
            'segments'     => $segments,
            'cost_minor'   => null,   // AT does not return cost per message in this endpoint [VERIFY]
            'error'        => $success ? null : ($resp['SMSMessageData']['Message'] ?? 'Unknown error'),
        ];
    }

    public function sendBatch(array $recipients, string $message, ?string $senderId = null): array
    {
        if (empty($recipients)) return [];

        $params = [
            'username' => $this->username,
            'to'       => implode(',', $recipients),
            'message'  => $message,
        ];
        if ($senderId) {
            $params['from'] = $senderId;
        }

        $resp     = $this->post($this->sendUrl(), $params);
        $results  = [];
        $rcpts    = $resp['SMSMessageData']['Recipients'] ?? [];

        foreach ($rcpts as $r) {
            $msisdn = $r['number'] ?? '';
            $status = strtolower($r['status'] ?? 'unknown');
            $results[$msisdn] = [
                'success'      => in_array($status, ['success','sent'], true),
                'provider_ref' => $r['messageId'] ?? null,
                'segments'     => SmsEncodingService::segmentCount($message),
                'cost_minor'   => null,
                'error'        => in_array($status, ['success','sent'], true) ? null : $status,
            ];
        }

        return $results;
    }

    // ── Delivery reports ──────────────────────────────────────────────────────

    public function parseDeliveryReport(array $payload): array
    {
        // [VERIFY] AT DLR field names: id, status, phoneNumber
        return [
            'provider_ref' => $payload['id']          ?? $payload['messageId']  ?? '',
            'status'       => $this->normaliseStatus($payload['status'] ?? ''),
            'raw'          => $payload,
        ];
    }

    public function parseInbound(array $payload): array
    {
        // [VERIFY] AT inbound SMS fields: from, to, text, date
        $body    = trim((string) ($payload['text'] ?? ''));
        $keyword = strtoupper(strtok($body, ' ') ?: $body);

        return [
            'msisdn'  => (string) ($payload['from']    ?? ''),
            'body'    => $body,
            'keyword' => $keyword,
            'raw'     => $payload,
        ];
    }

    public function providerSlug(): string
    {
        return 'africas_talking';
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function sendUrl(): string
    {
        return $this->isProduction ? self::PRODUCTION_URL : self::SANDBOX_URL;
    }

    private function normaliseStatus(string $status): string
    {
        $s = strtolower($status);
        return match (true) {
            in_array($s, ['deliveredtohandset','delivered'])          => 'delivered',
            in_array($s, ['failed','notdelivered','deliveryfailed'])  => 'failed',
            in_array($s, ['rejected'])                                => 'rejected',
            default                                                   => 'pending',
        };
    }

    private function post(string $url, array $params): array
    {
        $body = http_build_query($params);

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "apiKey: {$this->apiKey}\r\nAccept: application/json\r\nContent-Type: application/x-www-form-urlencoded\r\n",
                'content'       => $body,
                'timeout'       => 20,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true],
        ]);

        $raw  = @file_get_contents($url, false, $ctx);
        $data = $raw ? json_decode($raw, true) : null;
        return is_array($data) ? $data : ['error' => 'invalid_response', '_raw' => $raw];
    }
}
