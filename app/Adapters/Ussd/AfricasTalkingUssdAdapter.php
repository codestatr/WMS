<?php

declare(strict_types=1);

namespace App\Adapters\Ussd;

use App\Helpers\MsisdnHelper;

/**
 * AfricasTalkingUssdAdapter
 *
 * Handles the Africa's Talking USSD callback format.
 * [VERIFY] Field names and session flow against current AT USSD API documentation.
 * https://developers.africastalking.com/docs/ussd/handling
 */
class AfricasTalkingUssdAdapter implements UssdProviderInterface
{
    public function parseRequest(array $post): array
    {
        // [VERIFY] AT field names: sessionId, serviceCode, phoneNumber, text
        $sessionId   = trim((string) ($post['sessionId']   ?? $post['session_id']   ?? ''));
        $serviceCode = trim((string) ($post['serviceCode'] ?? $post['service_code'] ?? ''));
        $rawPhone    = trim((string) ($post['phoneNumber'] ?? $post['phone_number'] ?? ''));
        $text        = trim((string) ($post['text']        ?? ''));
        $network     = trim((string) ($post['networkCode'] ?? $post['network_code'] ?? ''));

        // Normalise MSISDN to E.164 (AT typically sends +2547XXXXXXXX)
        $msisdn = $this->normaliseMsisdn($rawPhone);

        // Extract last input segment from the full chain
        $parts     = $text === '' ? [] : explode('*', $text);
        $lastInput = $text === '' ? '' : end($parts);

        return [
            'session_id'   => $sessionId,
            'service_code' => $serviceCode,
            'msisdn'       => $msisdn,
            'text'         => $text,
            'last_input'   => $lastInput,
            'network_code' => $network,
        ];
    }

    public function formatResponse(string $text, bool $continue): string
    {
        $prefix = $continue ? 'CON' : 'END';
        return "{$prefix} {$text}";
    }

    public function providerSlug(): string
    {
        return 'africas_talking';
    }

    private function normaliseMsisdn(string $phone): string
    {
        // Simple E.164 pass-through — AT usually sends +XXX format
        $clean = preg_replace('/[^\d+]/', '', $phone);
        if (!str_starts_with($clean, '+')) {
            $clean = '+' . $clean;
        }
        return $clean ?: $phone;
    }
}
