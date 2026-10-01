<?php

declare(strict_types=1);

namespace App\Adapters\Payment;

/**
 * MobileMoneyInterface
 *
 * All adapters must implement this interface so domain logic
 * (push prompts, B2C payouts, reconciliation) is provider-neutral.
 *
 * NEVER log secrets, MSISDNs, or raw provider responses at INFO level.
 */
interface MobileMoneyInterface
{
    /**
     * Initiate a customer payment prompt (STK Push / USSD prompt).
     * Returns the provider's request ID for status queries.
     *
     * @param  string $msisdn         E.164 phone number
     * @param  int    $amountMinor    Amount in minor currency units
     * @param  string $accountRef     Customer account reference (e.g. invoice number)
     * @param  string $description    Short description shown on phone
     * @return array{request_id: string, status: string, raw?: array}
     */
    public function pushPrompt(
        string $msisdn,
        int    $amountMinor,
        string $accountRef,
        string $description = ''
    ): array;

    /**
     * Query the status of a previously initiated push request.
     *
     * @param  string $requestId  Provider request ID from pushPrompt()
     * @return array{status: string, result_code?: string, result_desc?: string}
     */
    public function queryStatus(string $requestId): array;

    /**
     * Send a B2C payout (business-to-customer disbursement).
     *
     * @param  string $msisdn         Recipient E.164 phone
     * @param  int    $amountMinor
     * @param  string $occasion       Short description
     * @return array{request_id: string, status: string}
     */
    public function b2cPayout(string $msisdn, int $amountMinor, string $occasion = ''): array;

    /**
     * Query a transaction by provider transaction ID.
     *
     * @return array{status: string, amount_minor?: int, raw?: array}
     */
    public function transactionStatus(string $transactionId): array;

    /**
     * Reverse a completed transaction (within provider-allowed window).
     *
     * @return array{status: string, raw?: array}
     */
    public function reverse(string $transactionId, int $amountMinor, string $remarks = ''): array;

    /**
     * Register C2B confirmation and validation URLs with the provider.
     * Called once during tenant setup.
     */
    public function registerC2bUrls(string $confirmationUrl, string $validationUrl): bool;

    /** Provider slug (e.g. 'mpesa_daraja', 'mock'). */
    public function providerSlug(): string;

    /** Currency code this adapter handles (e.g. 'KES'). */
    public function currencyCode(): string;
}
