<?php

declare(strict_types=1);

namespace App\Adapters\Ussd;

/**
 * UssdProviderInterface
 *
 * All USSD adapters must implement this interface.
 * The core application uses only this interface — providers are pluggable.
 *
 * Africa's Talking session flow (HTTP callback):
 *   Provider POSTs: sessionId, serviceCode, phoneNumber, text (full chain)
 *   App replies with: "CON <menu>" (continue) or "END <message>" (terminate)
 */
interface UssdProviderInterface
{
    /**
     * Parse an inbound USSD HTTP callback into a normalised request array.
     *
     * @param  array $httpPost   Raw $_POST or parsed JSON body
     * @return array{
     *   session_id:    string,
     *   service_code:  string,
     *   msisdn:        string,   // E.164 normalised
     *   text:          string,   // full input chain e.g. "1*2*3"
     *   last_input:    string,   // only the last segment
     *   network_code?: string,
     * }
     */
    public function parseRequest(array $httpPost): array;

    /**
     * Format a response to send back to the provider.
     *
     * @param  string $text       Menu or message text
     * @param  bool   $continue   true = CON (session continues), false = END (terminate)
     * @return string             Raw response string
     */
    public function formatResponse(string $text, bool $continue): string;

    /**
     * Provider slug identifier (e.g. 'africas_talking', 'generic').
     */
    public function providerSlug(): string;
}
