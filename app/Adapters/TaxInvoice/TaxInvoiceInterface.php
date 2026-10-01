<?php

declare(strict_types=1);

namespace App\Adapters\TaxInvoice;

/**
 * TaxInvoiceInterface
 *
 * All e-invoicing / fiscal device adapters must implement this interface.
 * The core application uses only this interface — providers are pluggable.
 *
 * East Africa targets:
 *   KE — KRA eTIMS (Kenya Revenue Authority, Electronic Tax Invoice Management System)
 *   UG — URA EFRIS (Uganda Revenue Authority, Electronic Fiscal Receipting & Invoicing System) [FUTURE]
 *   TZ — TRA VFD  (Tanzania Revenue Authority, Virtual Fiscal Device) [FUTURE]
 *
 * [VERIFY] All endpoint URLs, field names, signing algorithms, and response codes
 * against the current KRA eTIMS API specification before go-live.
 * KRA eTIMS Sandbox: https://etims-api.kra.go.ke/etims-api (verify current URL)
 */
interface TaxInvoiceInterface
{
    /**
     * Submit a signed invoice to the tax authority.
     *
     * @param  array $invoice  Normalised invoice data (see buildPayload())
     * @return array{
     *   success:       bool,
     *   provider_ref:  string|null,   // Tax authority's receipt/invoice number
     *   qr_code_data:  string|null,   // QR code content for printing
     *   signed_at:     string|null,   // ISO-8601 datetime of signing
     *   error?:        string,
     *   raw?:          array,
     * }
     */
    public function submit(array $invoice): array;

    /**
     * Poll the tax authority for the current status of a submitted invoice.
     *
     * @param  string $providerRef  The reference returned by submit()
     * @return array{
     *   status:       string,   // 'accepted'|'rejected'|'pending'
     *   provider_ref: string,
     *   error?:       string,
     * }
     */
    public function getStatus(string $providerRef): array;

    /**
     * Provider/country slug identifier (e.g. 'kra_etims', 'ura_efris').
     */
    public function providerSlug(): string;

    /**
     * Whether the adapter is operating in sandbox/test mode.
     */
    public function isSandbox(): bool;
}
