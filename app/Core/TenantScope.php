<?php

declare(strict_types=1);

namespace App\Core;

/**
 * TenantScope — holds the resolved current tenant for the request lifecycle.
 *
 * Injected into BaseModel and any service that needs tenant context.
 * Never stored in a static variable that survives across requests on non-FPM
 * setups; always set fresh per request by TenantMiddleware.
 */
class TenantScope
{
    private array $tenant;

    public function __construct(array $tenantRow)
    {
        $this->tenant = $tenantRow;
    }

    public function id(): int
    {
        return (int) $this->tenant['id'];
    }

    public function adminAreaId(): ?int
    {
        return isset($this->tenant['admin_area_id']) ? (int) $this->tenant['admin_area_id'] : null;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->tenant[$key] ?? $default;
    }

    public function all(): array
    {
        return $this->tenant;
    }

    public function is(string $type): bool
    {
        return ($this->tenant['type'] ?? '') === $type;
    }

    public function type(): string
    {
        return (string) ($this->tenant['type'] ?? 'operator');
    }

    public function primaryColor(): ?string
    {
        return $this->tenant['primary_color'] ?? null;
    }

    public function productName(): string
    {
        return function_exists('wms_brand_name')
            ? wms_brand_name($this)
            : (string) ($this->tenant['product_name'] ?? $this->tenant['name'] ?? 'WMS');
    }

    public function logoPath(): ?string
    {
        return $this->tenant['logo_path'] ?? null;
    }

    public function footerCreditVisible(): bool
    {
        return boolish($this->tenant['footer_credit_visible'] ?? true, true);
    }

    public function country(): string
    {
        return $this->tenant['country'] ?? 'KE';
    }

    public function defaultLocale(): string
    {
        return $this->tenant['default_locale'] ?? 'en';
    }

    public function currencyCode(): string
    {
        return $this->tenant['currency_code'] ?? 'KES';
    }

    public function timezone(): string
    {
        return $this->tenant['timezone'] ?? 'UTC';
    }
}
