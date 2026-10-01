<?php

declare(strict_types=1);

namespace App\Adapters\Payment;


/**
 * MpesaDarajaAdapter — Full Safaricom Daraja API implementation.
 *
 * Uses Safaricom's Daraja endpoints. Tenant credentials and account access
 * must be configured before live transactions can be made.
 *
 * Implements:
 *  - OAuth 2.0 token with in-process caching (not persisted — no Redis needed)
 *  - STK Push (LipaNaMpesa Online) + QueryStatus fallback
 *  - C2B paybill/till: RegisterURL, ValidationCallback, ConfirmationCallback
 *  - B2C payout with security credential (initiator password × Safaricom certificate)
 *  - TransactionStatus query
 *  - Reversal
 *
 * SECURITY: consumer secret, passkey, and initiator password are passed in
 * via constructor (resolved by AdapterRegistry from encrypted tenant_secrets).
 * NEVER log these values.
 */
class MpesaDarajaAdapter implements MobileMoneyInterface
{
    private const SANDBOX_BASE    = 'https://sandbox.safaricom.co.ke';
    private const PRODUCTION_BASE = 'https://api.safaricom.co.ke';

    private string $consumerKey;
    private string $consumerSecret;
    private string $passkey;
    private string $shortcode;
    private bool   $isProduction;
    private string $callbackBase;
    private string $initiatorName;
    private string $initiatorPassword;
    private string $transactionType;

    /** In-process token cache: ['token' => string, 'expires_at' => int] */
    private ?array $tokenCache = null;

    public function __construct(
        string $consumerKey,
        string $consumerSecret,
        string $passkey,
        string $shortcode,
        bool   $isProduction,
        string $callbackBase,
        string $initiatorName = '',
        string $initiatorPassword = '',
        string $transactionType = 'CustomerPayBillOnline'
    ) {
        $this->consumerKey    = $consumerKey;
        $this->consumerSecret = $consumerSecret;
        $this->passkey        = $passkey;
        $this->shortcode      = $shortcode;
        $this->isProduction   = $isProduction;
        $this->callbackBase   = rtrim($callbackBase, '/');
        $this->initiatorName = $initiatorName;
        $this->initiatorPassword = $initiatorPassword;
        if (!in_array($transactionType, ['CustomerPayBillOnline', 'CustomerBuyGoodsOnline'], true)) {
            throw new \InvalidArgumentException('Invalid M-Pesa STK transaction type.');
        }
        $this->transactionType = $transactionType;
    }

    // ── Interface implementation ──────────────────────────────────────────────

    public function pushPrompt(string $msisdn, int $amountMinor, string $accountRef, string $description = ''): array
    {
        if ($amountMinor < 1) {
            throw new \InvalidArgumentException('M-Pesa payment amount must be positive.');
        }
        $amount    = max(1, (int) round($amountMinor / 100));
        $timestamp = date('YmdHis');
        $password  = base64_encode($this->shortcode . $this->passkey . $timestamp);

        $payload = [
            'BusinessShortCode' => $this->shortcode,
            'Password'          => $password,
            'Timestamp'         => $timestamp,
            'TransactionType'   => $this->transactionType,
            'Amount'            => $amount,
            'PartyA'            => ltrim($msisdn, '+'),      // MSISDN without +
            'PartyB'            => $this->shortcode,
            'PhoneNumber'       => ltrim($msisdn, '+'),
            'CallBackURL'       => $this->callbackBase . '/stk',
            'AccountReference'  => substr($accountRef, 0, 12),
            'TransactionDesc'   => substr($description ?: 'Payment', 0, 13),
        ];

        $resp = $this->post('/mpesa/stkpush/v1/processrequest', $payload);

        return [
            'request_id' => $resp['CheckoutRequestID'] ?? '',
            'status'     => isset($resp['ResponseCode']) && $resp['ResponseCode'] === '0' ? 'pending' : 'failed',
            'raw'        => $resp,
        ];
    }

    public function queryStatus(string $requestId): array
    {
        $timestamp = date('YmdHis');
        $password  = base64_encode($this->shortcode . $this->passkey . $timestamp);

        $resp = $this->post('/mpesa/stkpushquery/v1/query', [
            'BusinessShortCode' => $this->shortcode,
            'Password'          => $password,
            'Timestamp'         => $timestamp,
            'CheckoutRequestID' => $requestId,
        ]);

        $resultCode = $resp['ResultCode'] ?? null;

        return [
            'status'      => match ($resultCode) {
                '0'       => 'success',
                '1032'    => 'cancelled',
                null      => 'pending',
                default   => 'failed',
            },
            'result_code' => (string) ($resultCode ?? ''),
            'result_desc' => $resp['ResultDesc'] ?? '',
            'raw'         => $resp,
        ];
    }

    /**
     * Initiate a B2C payout; Daraja delivers the final result asynchronously.
     */
    public function b2cPayout(string $msisdn, int $amountMinor, string $occasion = ''): array
    {
        $this->assertInitiatorConfigured();
        $amount      = max(1, (int) round($amountMinor / 100));
        $secCred     = $this->buildSecurityCredential($this->initiatorPassword);

        $resp = $this->post('/mpesa/b2c/v3/paymentrequest', [
            'OriginatorConversationID' => 'W' . date('ymdHis') . bin2hex(random_bytes(3)),
            'InitiatorName'      => $this->initiatorName,
            'SecurityCredential' => $secCred,
            'CommandID'          => 'BusinessPayment',
            'Amount'             => $amount,
            'PartyA'             => $this->shortcode,
            'PartyB'             => ltrim($msisdn, '+'),
            'Remarks'            => substr($occasion ?: 'Payout', 0, 100),
            'QueueTimeOutURL'    => $this->callbackBase . '/b2c_timeout',
            'ResultURL'          => $this->callbackBase . '/b2c_result',
            'Occassion'          => substr($occasion, 0, 100),
        ]);

        return [
            'request_id' => $resp['ConversationID'] ?? $resp['OriginatorConversationID'] ?? '',
            'status'     => isset($resp['ResponseCode']) && $resp['ResponseCode'] === '0' ? 'pending' : 'failed',
            'raw'        => $resp,
        ];
    }

    public function transactionStatus(string $transactionId): array
    {
        $this->assertInitiatorConfigured();
        $resp = $this->post('/mpesa/transactionstatus/v1/query', [
            'Initiator'          => $this->initiatorName,
            'SecurityCredential' => $this->buildSecurityCredential($this->initiatorPassword),
            'CommandID'          => 'TransactionStatusQuery',
            'TransactionID'      => $transactionId,
            'PartyA'             => $this->shortcode,
            'IdentifierType'     => '4',
            'ResultURL'          => $this->callbackBase . '/status_result',
            'QueueTimeOutURL'    => $this->callbackBase . '/status_timeout',
            'Remarks'            => 'Status query',
            'Occasion'           => '',
        ]);

        return ['status' => ($resp['ResponseCode'] ?? null) === '0' ? 'pending' : 'failed', 'raw' => $resp];
    }

    public function reverse(string $transactionId, int $amountMinor, string $remarks = ''): array
    {
        $this->assertInitiatorConfigured();
        if ($amountMinor < 1) {
            throw new \InvalidArgumentException('Reversal amount must be positive.');
        }
        $resp = $this->post('/mpesa/reversal/v1/request', [
            'Initiator'              => $this->initiatorName,
            'SecurityCredential'     => $this->buildSecurityCredential($this->initiatorPassword),
            'CommandID'              => 'TransactionReversal',
            'TransactionID'          => $transactionId,
            'Amount'                 => max(1, (int) round($amountMinor / 100)),
            'ReceiverParty'          => $this->shortcode,
            'ReceiverIdentifierType' => '4',
            'ResultURL'              => $this->callbackBase . '/reversal_result',
            'QueueTimeOutURL'        => $this->callbackBase . '/reversal_timeout',
            'Remarks'                => substr($remarks ?: 'Reversal', 0, 100),
            'Occassion'              => '',
        ]);

        return ['status' => ($resp['ResponseCode'] ?? null) === '0' ? 'pending' : 'failed', 'raw' => $resp];
    }

    public function registerC2bUrls(string $confirmationUrl = '', string $validationUrl = ''): bool
    {
        $confirmationUrl = $confirmationUrl !== '' ? $confirmationUrl : $this->callbackBase . '/c2b_confirm';
        $validationUrl = $validationUrl !== '' ? $validationUrl : $this->callbackBase . '/c2b_validate';
        $resp = $this->post('/mpesa/c2b/v2/registerurl', [
            'ShortCode'       => $this->shortcode,
            'ResponseType'    => 'Completed',
            'ConfirmationURL' => $confirmationUrl,
            'ValidationURL'   => $validationUrl,
        ]);
        return ($resp['ResponseCode'] ?? '') === '0';
    }

    public function providerSlug(): string  { return 'mpesa_daraja'; }
    public function currencyCode(): string  { return 'KES'; }

    // ── HTTP helpers ──────────────────────────────────────────────────────────

    private function baseUrl(): string
    {
        return $this->isProduction ? self::PRODUCTION_BASE : self::SANDBOX_BASE;
    }

    private function getToken(): string
    {
        // Return cached token if still valid (with 60s buffer)
        if ($this->tokenCache && $this->tokenCache['expires_at'] > time() + 60) {
            return $this->tokenCache['token'];
        }

        $url      = $this->baseUrl() . '/oauth/v1/generate?grant_type=client_credentials';
        $encoded  = base64_encode($this->consumerKey . ':' . $this->consumerSecret);

        $ctx = stream_context_create([
            'http' => [
                'method'  => 'GET',
                'header'  => "Authorization: Basic {$encoded}\r\nAccept: application/json\r\n",
                'timeout' => 15,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true],
        ]);

        $raw  = @file_get_contents($url, false, $ctx);
        $data = $raw ? json_decode($raw, true) : null;

        if (!$data || empty($data['access_token'])) {
            throw new \RuntimeException('MpesaDaraja: Failed to obtain OAuth token. Check Daraja credentials and environment.');
        }

        $expiresIn = (int) ($data['expires_in'] ?? 3600);
        $this->tokenCache = [
            'token'      => $data['access_token'],
            'expires_at' => time() + $expiresIn,
        ];

        return $this->tokenCache['token'];
    }

    private function post(string $path, array $payload): array
    {
        $token = $this->getToken();
        $url   = $this->baseUrl() . $path;
        $body  = json_encode($payload);

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Authorization: Bearer {$token}\r\nContent-Type: application/json\r\nAccept: application/json\r\n",
                'content'       => $body,
                'timeout'       => 30,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true],
        ]);

        $raw  = @file_get_contents($url, false, $ctx);
        $data = $raw ? json_decode($raw, true) : [];

        return is_array($data) ? $data : ['error' => 'Invalid JSON response', 'raw' => $raw];
    }

    /**
     * Build the Daraja security credential with the environment certificate.
     *
     * @param string $initiatorPassword  Raw initiator password from tenant_secrets
     */
    private function buildSecurityCredential(string $initiatorPassword): string
    {
        $certFile = $this->isProduction
            ? base_path('storage/certs/safaricom_production.cer')
            : base_path('storage/certs/safaricom_sandbox.cer');

        if (!file_exists($certFile)) {
            throw new \RuntimeException('MpesaDaraja: Safaricom certificate not found at ' . $certFile);
        }

        $pubKey  = openssl_pkey_get_public('file://' . $certFile);
        if ($pubKey === false) {
            throw new \RuntimeException('MpesaDaraja: Unable to read Safaricom certificate.');
        }
        $encrypted = '';
        if (!openssl_public_encrypt($initiatorPassword, $encrypted, $pubKey, OPENSSL_PKCS1_PADDING)) {
            throw new \RuntimeException('MpesaDaraja: Failed to encrypt initiator password.');
        }
        return base64_encode($encrypted);
    }

    private function assertInitiatorConfigured(): void
    {
        if ($this->initiatorName === '' || $this->initiatorPassword === '') {
            throw new \RuntimeException('M-Pesa initiator credentials are not configured for this tenant.');
        }
    }
}
