<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * CountryPackService — load country-specific configuration.
 *
 * Country packs live in config/countries/{iso2}.php
 * Each returns an array with keys:
 *   currency_code, default_locale, timezone, tax_rates[],
 *   payment_providers[], ussd_providers[], admin_area_levels[],
 *   phone_prefix, phone_format_regex, national_id_label,
 *   fiscal_year_start (MM-DD), holidays_file
 *
 * If a country pack file does not exist, falls back to generic defaults.
 * DB country_settings overrides file values.
 *
 * [VERIFY] all values against authoritative government sources per country.
 */
class CountryPackService
{
    /** Loaded pack cache [iso2 => array] */
    private static array $cache = [];

    public function __construct(private Database $db) {}

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Get the full config for a country.
     */
    public function get(string $iso2): array
    {
        $iso2 = strtoupper(trim($iso2));
        if (isset(self::$cache[$iso2])) return self::$cache[$iso2];

        $pack = $this->loadFile($iso2);
        $pack = $this->mergeDbSettings($iso2, $pack);

        self::$cache[$iso2] = $pack;
        return $pack;
    }

    /**
     * Get a single config value with dot-notation.
     * E.g. get('KE', 'payment_providers.mpesa.shortcode')
     */
    public function value(string $iso2, string $dotKey, mixed $default = null): mixed
    {
        $pack = $this->get($iso2);
        $keys = explode('.', $dotKey);
        $node = $pack;

        foreach ($keys as $k) {
            if (!is_array($node) || !array_key_exists($k, $node)) {
                return $default;
            }
            $node = $node[$k];
        }
        return $node;
    }

    /**
     * List all available country packs (file + DB).
     */
    public function available(): array
    {
        $fromFiles = [];
        $dir = base_path('config/countries');
        if (is_dir($dir)) {
            foreach (glob($dir . '/*.php') as $f) {
                $fromFiles[] = strtoupper(basename($f, '.php'));
            }
        }

        $fromDb = array_column(
            $this->db->select("SELECT iso2 FROM country_settings ORDER BY iso2", []),
            'iso2'
        );

        return array_values(array_unique(array_merge($fromFiles, $fromDb)));
    }

    /**
     * Validate a phone number against the country's format regex.
     * Returns normalised E.164 string or null if invalid.
     */
    public function normalisePhone(string $phone, string $iso2): ?string
    {
        $pack   = $this->get($iso2);
        $prefix = $pack['phone_prefix'] ?? '';
        $regex  = $pack['phone_format_regex'] ?? null;

        // Strip non-digits except leading +
        $clean = preg_replace('/[^\d+]/', '', $phone);
        if (!str_starts_with($clean, '+')) {
            $clean = '+' . ltrim($prefix, '+') . ltrim($clean, '0');
        }

        if ($regex && !preg_match($regex, $clean)) return null;
        return $clean;
    }

    /**
     * Default tax rate for a country.
     */
    public function defaultTaxRate(string $iso2): float
    {
        return (float)$this->value($iso2, 'tax_rates.vat', 16.0);
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function loadFile(string $iso2): array
    {
        $path = base_path("config/countries/{$iso2}.php");
        $pack = file_exists($path) ? (require $path) : [];
        return array_merge($this->defaults(), $pack);
    }

    private function mergeDbSettings(string $iso2, array $pack): array
    {
        $row = $this->db->selectOne(
            "SELECT * FROM country_settings WHERE iso2=? LIMIT 1", [$iso2]
        );
        if (!$row) return $pack;

        if ($row['currency_code'])  $pack['currency_code']  = $row['currency_code'];
        if ($row['default_locale']) $pack['default_locale'] = $row['default_locale'];
        if ($row['timezone'])       $pack['timezone']       = $row['timezone'];
        return $pack;
    }

    private function defaults(): array
    {
        return [
            'currency_code'       => 'USD',
            'default_locale'      => 'en',
            'timezone'            => 'UTC',
            'phone_prefix'        => '',
            'phone_format_regex'  => null,
            'national_id_label'   => 'National ID',
            'fiscal_year_start'   => '01-01',
            'tax_rates'           => ['vat' => 16.0],
            'payment_providers'   => [],
            'ussd_providers'      => [],
            'admin_area_levels'   => [],
            'holidays_file'       => null,
            'is_skeleton'         => true,
        ];
    }
}
