<?php

declare(strict_types=1);

namespace App\Adapters\Sms;

/**
 * SmsProviderInterface
 *
 * All SMS adapters must implement this interface.
 * The core application uses only this interface — providers are pluggable.
 */
interface SmsProviderInterface
{
    /**
     * Send a single SMS message.
     *
     * @param  string      $msisdn    E.164 recipient phone number
     * @param  string      $message   Message body (already encoded correctly)
     * @param  string|null $senderId  Alphanumeric sender ID if supported, or null
     * @return array{
     *   success:      bool,
     *   provider_ref: string|null,  // Provider's message ID for delivery tracking
     *   segments:     int,
     *   cost_minor:   int|null,     // Estimated cost in minor currency units, or null
     *   error?:       string,
     * }
     */
    public function send(string $msisdn, string $message, ?string $senderId = null): array;

    /**
     * Send to multiple recipients (batch).
     * Returns indexed array of send() results keyed by MSISDN.
     *
     * @param  string[] $recipients  E.164 phones
     * @return array<string, array>
     */
    public function sendBatch(array $recipients, string $message, ?string $senderId = null): array;

    /**
     * Parse an inbound delivery report HTTP callback.
     *
     * @param  array $payload  Raw POST or JSON body
     * @return array{
     *   provider_ref: string,
     *   status:       string,   // 'delivered'|'failed'|'rejected'|'pending'
     *   raw:          array,
     * }
     */
    public function parseDeliveryReport(array $payload): array;

    /**
     * Parse an inbound message (MO) callback.
     *
     * @return array{
     *   msisdn:   string,
     *   body:     string,
     *   keyword?: string,
     *   raw:      array,
     * }
     */
    public function parseInbound(array $payload): array;

    /** Provider slug identifier. */
    public function providerSlug(): string;
}
