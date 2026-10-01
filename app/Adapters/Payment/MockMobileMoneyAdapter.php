<?php

declare(strict_types=1);

namespace App\Adapters\Payment;

/**
 * MockMobileMoneyAdapter — realistic simulator for development and testing.
 * CLI companion: php bin/momo-simulate.php
 * Admin page:    /admin/momo-simulator
 */
class MockMobileMoneyAdapter implements MobileMoneyInterface
{
    private string $callbackBase;

    public function __construct(string $callbackBase)
    {
        $this->callbackBase = $callbackBase;
    }

    public function pushPrompt(string $msisdn, int $amountMinor, string $accountRef, string $description = ''): array
    {
        $requestId = 'MOCK-' . strtoupper(bin2hex(random_bytes(8)));
        
        $scenario = 'success';
        $delaySeconds = 1;
        $queueDir = sys_get_temp_dir();
        $payload = [
            'mock_request_id' => $requestId,
            'mock_scenario'   => $scenario,
            'mock_delay'      => $delaySeconds,
            'amount_minor'    => $amountMinor,
            'account_ref'     => $accountRef,
            'msisdn'          => $msisdn,
            'currency_code'   => 'KES'
        ];
        
        @file_put_contents($queueDir . '/mock_momo_' . $requestId . '.json', json_encode($payload));

        return [
            'request_id' => $requestId,
            'status'     => 'pending',
            'raw'        => ['MerchantRequestID' => 'MOCK-MR-' . strtoupper(bin2hex(random_bytes(4)))]
        ];
    }

    public function queryStatus(string $requestId): array
    {
        return ['status' => 'pending'];
    }

    public function b2cPayout(string $msisdn, int $amountMinor, string $occasion = ''): array
    {
        $requestId = 'MOCK-B2C-' . strtoupper(bin2hex(random_bytes(6)));
        return ['request_id' => $requestId, 'status' => 'pending'];
    }

    public function transactionStatus(string $transactionId): array
    {
        return ['status' => 'completed', 'amount_minor' => 1000];
    }

    public function reverse(string $transactionId, int $amountMinor, string $remarks = ''): array
    {
        return ['status' => 'reversed'];
    }

    public function registerC2bUrls(string $confirmationUrl, string $validationUrl): bool
    {
        return true;
    }

    public function providerSlug(): string
    {
        return 'mock';
    }

    public function currencyCode(): string
    {
        return 'KES';
    }
}
