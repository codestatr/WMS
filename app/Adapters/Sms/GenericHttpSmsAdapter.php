<?php

declare(strict_types=1);

namespace App\Adapters\Sms;

use App\Services\SmsEncodingService;

/**
 * GenericHttpSmsAdapter
 *
 * A flexible HTTP adapter for any SMS gateway that accepts a simple
 * GET or POST request with configurable field mapping.
 *
 * Configure per-tenant via tenant_settings:
 *   sms_gateway_url          → full URL template (supports {msisdn}, {message}, {sender})
 *   sms_gateway_method       → GET | POST
 *   sms_gateway_auth_header  → e.g. "Authorization: Bearer TOKEN"
 *   sms_gateway_field_msisdn → field name for recipient (default 'to')
 *   sms_gateway_field_body   → field name for message (default 'message')
 *   sms_gateway_field_sender → field name for sender ID (default 'from')
 *   sms_gateway_success_key  → JSON key to check for success (default 'status')
 *   sms_gateway_success_val  → value of success key (default 'success')
 */
class GenericHttpSmsAdapter implements SmsProviderInterface
{
    public function __construct(
        private string $gatewayUrl,
        private string $method           = 'POST',
        private string $authHeader        = '',
        private string $fieldMsisdn       = 'to',
        private string $fieldBody         = 'message',
        private string $fieldSender       = 'from',
        private string $successKey        = 'status',
        private string $successVal        = 'success',
        private string $refKey            = 'messageId',
    ) {}

    public function send(string $msisdn, string $message, ?string $senderId = null): array
    {
        $params = [
            $this->fieldMsisdn => $msisdn,
            $this->fieldBody   => $message,
        ];
        if ($senderId && $this->fieldSender) {
            $params[$this->fieldSender] = $senderId;
        }

        $resp     = $this->request($params);
        $success  = isset($resp[$this->successKey])
            && strtolower((string) $resp[$this->successKey]) === strtolower($this->successVal);

        return [
            'success'      => $success,
            'provider_ref' => $resp[$this->refKey] ?? null,
            'segments'     => SmsEncodingService::segmentCount($message),
            'cost_minor'   => null,
            'error'        => $success ? null : ($resp['error'] ?? $resp['message'] ?? 'Send failed'),
        ];
    }

    public function sendBatch(array $recipients, string $message, ?string $senderId = null): array
    {
        $results = [];
        foreach ($recipients as $msisdn) {
            $results[$msisdn] = $this->send($msisdn, $message, $senderId);
        }
        return $results;
    }

    public function parseDeliveryReport(array $payload): array
    {
        return [
            'provider_ref' => (string) ($payload['id']     ?? $payload['messageId'] ?? ''),
            'status'       => (string) ($payload['status'] ?? 'pending'),
            'raw'          => $payload,
        ];
    }

    public function parseInbound(array $payload): array
    {
        $body    = trim((string) ($payload['message'] ?? $payload['text'] ?? ''));
        $keyword = strtoupper(strtok($body, ' ') ?: $body);
        return [
            'msisdn'  => (string) ($payload['from'] ?? $payload['msisdn'] ?? ''),
            'body'    => $body,
            'keyword' => $keyword,
            'raw'     => $payload,
        ];
    }

    public function providerSlug(): string
    {
        return 'generic_http';
    }

    private function request(array $params): array
    {
        $headers  = "Content-Type: application/x-www-form-urlencoded\r\n";
        if ($this->authHeader) {
            $headers .= $this->authHeader . "\r\n";
        }
        $headers .= "Accept: application/json\r\n";

        $url     = $this->gatewayUrl;
        $content = '';

        if (strtoupper($this->method) === 'GET') {
            $url    .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
        } else {
            $content = http_build_query($params);
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => strtoupper($this->method),
                'header'        => $headers,
                'content'       => $content,
                'timeout'       => 20,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true],
        ]);

        $raw  = @file_get_contents($url, false, $ctx);
        $data = $raw ? json_decode($raw, true) : null;
        return is_array($data) ? $data : ['error' => 'invalid_response'];
    }
}
