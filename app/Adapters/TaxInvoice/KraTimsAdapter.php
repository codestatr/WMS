<?php

declare(strict_types=1);

namespace App\Adapters\TaxInvoice;

/**
 * KraTimsAdapter — KRA eTIMS integration for Kenya.
 *
 * [VERIFY] ALL of the following against the current KRA eTIMS API specification
 * before enabling in production:
 *   - Endpoint URLs (sandbox vs production)
 *   - Authentication method (device serial, certificate, OAuth token)
 *   - Request payload field names and data types
 *   - Invoice signing algorithm (RSA-SHA256 or HMAC)
 *   - QR code format and content
 *   - Status polling endpoint and response schema
 *   - Retry policy and rate limits
 *
 * Reference: https://www.kra.go.ke/en/helping-tax-payers/etims
 * The sandbox URL below is illustrative — confirm with KRA developer portal.
 *
 * Credentials required (stored encrypted in tenant_secrets):
 *   kra_etims_device_serial  — assigned device serial number
 *   kra_etims_private_key    — PEM private key for request signing
 *   kra_etims_taxpayer_pin   — KRA PIN of the taxpayer
 */
class KraTimsAdapter implements TaxInvoiceInterface
{
    // [VERIFY] These URLs with current KRA eTIMS developer documentation
    private const SANDBOX_BASE    = 'https://etims-sbx.kra.go.ke/etims-api';
    private const PRODUCTION_BASE = 'https://etims.kra.go.ke/etims-api';

    // [VERIFY] Endpoint paths
    private const EP_SUBMIT = '/saveInvoice';
    private const EP_STATUS = '/getInvoiceStatus';

    public function __construct(
        private string $deviceSerial,
        private string $taxpayerPin,
        private string $privateKeyPem,   // PEM-encoded RSA private key
        private bool   $sandbox = true
    ) {}

    // ── Submit ────────────────────────────────────────────────────────────────

    public function submit(array $invoice): array
    {
        throw new \RuntimeException(
            'KRA eTIMS submission is disabled until this adapter is implemented and certified against the current OSCU/VSCU specification.'
        );
        $payload = $this->buildPayload($invoice);

        // Sign the payload [VERIFY] signing algorithm with KRA spec
        $signature = $this->sign(json_encode($payload, JSON_UNESCAPED_UNICODE));

        $body = json_encode([
            'deviceSerial' => $this->deviceSerial,
            'taxpayerPin'  => $this->taxpayerPin,
            'invoice'      => $payload,
            'signature'    => $signature,
        ], JSON_UNESCAPED_UNICODE);

        $raw = $this->post(self::EP_SUBMIT, $body);

        // [VERIFY] Response field names: resultCd (result code), resultMsg, resultDt (datetime),
        //          data.invoiceNumber, data.qrCode, data.intrlData (internal data for QR)
        $success  = isset($raw['resultCd']) && (string)$raw['resultCd'] === '000';
        $provRef  = $raw['data']['invoiceNumber']  ?? ($raw['data']['intrlData']    ?? null);
        $qrData   = $raw['data']['qrCode']          ?? ($raw['data']['qrCodeData']  ?? null);
        $signedAt = $raw['resultDt']                ?? (new \DateTime())->format('Y-m-d\TH:i:s');

        return [
            'success'      => $success,
            'provider_ref' => $provRef ? (string)$provRef : null,
            'qr_code_data' => $qrData ? (string)$qrData  : null,
            'signed_at'    => $signedAt ? (string)$signedAt : null,
            'error'        => $success ? null : ($raw['resultMsg'] ?? 'eTIMS error'),
            'raw'          => $raw,
        ];
    }

    // ── Status poll ───────────────────────────────────────────────────────────

    public function getStatus(string $providerRef): array
    {
        $body = json_encode([
            'deviceSerial'  => $this->deviceSerial,
            'taxpayerPin'   => $this->taxpayerPin,
            'invoiceNumber' => $providerRef,
        ]);

        $raw    = $this->post(self::EP_STATUS, $body);
        $code   = (string)($raw['resultCd'] ?? '');
        $status = match ($code) {
            '000'   => 'accepted',
            '001'   => 'pending',
            default => 'rejected',
        };

        return [
            'status'       => $status,
            'provider_ref' => $providerRef,
            'error'        => $status !== 'accepted' ? ($raw['resultMsg'] ?? null) : null,
        ];
    }

    public function providerSlug(): string { return 'kra_etims'; }
    public function isSandbox(): bool      { return $this->sandbox; }

    // ── Payload builder ───────────────────────────────────────────────────────

    /**
     * Build the eTIMS invoice payload from normalised WMS invoice data.
     *
     * [VERIFY] All field names, codes, and formats against the KRA eTIMS
     * Technical Specification document before go-live.
     *
     * @param array $invoice  Keys: invoice_number, invoice_date, customer_name,
     *                        customer_pin, items[], total_minor, tax_minor, currency_code
     */
    private function buildPayload(array $invoice): array
    {
        $items = [];
        foreach ($invoice['items'] ?? [] as $i => $item) {
            // [VERIFY] field names: itemSeq, itemNm, qty, prc, splyAmt, taxblAmt, taxAmt
            $items[] = [
                'itemSeq'  => $i + 1,
                'itemNm'   => mb_substr((string)($item['name'] ?? 'Service'), 0, 100),
                'qty'      => (float)($item['quantity'] ?? 1),
                'prc'      => round((int)($item['unit_price_minor'] ?? 0) / 100, 2),
                'splyAmt'  => round((int)($item['total_minor'] ?? 0) / 100, 2),
                'taxblAmt' => round((int)($item['taxable_minor'] ?? $item['total_minor'] ?? 0) / 100, 2),
                'taxAmt'   => round((int)($item['tax_minor'] ?? 0) / 100, 2),
                'taxTyCd'  => $item['tax_type_code'] ?? 'A',   // [VERIFY] tax type codes with KRA
            ];
        }

        return [
            // [VERIFY] all field names with KRA eTIMS spec
            'invcNo'     => (string)($invoice['invoice_number'] ?? ''),
            'salesDt'    => date('Ymd', strtotime($invoice['invoice_date'] ?? 'now')),
            'rcptTyCd'   => 'S',   // S = Sale [VERIFY]
            'pmtTyCd'    => $invoice['payment_type_code'] ?? 'CASH',   // [VERIFY]
            'custNm'     => mb_substr((string)($invoice['customer_name'] ?? ''), 0, 100),
            'custTpin'   => (string)($invoice['customer_pin'] ?? ''),
            'currency'   => strtoupper((string)($invoice['currency_code'] ?? 'KES')),
            'totTaxblAmt'=> round((int)($invoice['taxable_minor']   ?? $invoice['total_minor'] ?? 0) / 100, 2),
            'totTaxAmt'  => round((int)($invoice['tax_minor']       ?? 0) / 100, 2),
            'totAmt'     => round((int)($invoice['total_minor']     ?? 0) / 100, 2),
            'itemList'   => $items,
        ];
    }

    // ── Signing ───────────────────────────────────────────────────────────────

    /**
     * Sign the payload string using RSA-SHA256.
     * [VERIFY] signing algorithm and encoding (base64, hex) with KRA specification.
     */
    private function sign(string $data): string
    {
        if (!$this->privateKeyPem) throw new \RuntimeException('KRA eTIMS signing key is not configured.');

        $key = openssl_pkey_get_private($this->privateKeyPem);
        if (!$key) throw new \RuntimeException('KRA eTIMS signing key is invalid.');

        if (!openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('KRA eTIMS request signing failed.');
        }
        return base64_encode($signature);
    }

    // ── HTTP ──────────────────────────────────────────────────────────────────

    private function post(string $endpoint, string $body): array
    {
        $base = $this->sandbox ? self::SANDBOX_BASE : self::PRODUCTION_BASE;
        $url  = $base . $endpoint;

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'content'       => $body,
                'timeout'       => 30,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true],
        ]);

        $raw  = @file_get_contents($url, false, $ctx);
        $data = $raw ? json_decode($raw, true) : null;
        return is_array($data) ? $data : ['resultCd' => 'ERR', 'resultMsg' => 'No response', '_raw' => $raw];
    }
}
