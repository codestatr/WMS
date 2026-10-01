<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Translator — I18N engine
 *
 * Features:
 *  - Loads PHP catalogues from lang/{locale}/{domain}.php
 *  - CLDR-aware plural forms via tn()
 *  - Named placeholder substitution: t('key', ['name' => 'Jane'])
 *  - Fallback chain per locale (e.g. lg → sw → en)
 *  - ext-intl MessageFormatter when available; pure-PHP fallback
 *  - Logs missing keys to translations_missing_log table (async)
 *  - Locale-aware number, money, and date formatting
 */
class Translator
{
    private static ?Translator $instance = null;

    private string   $locale;
    private string   $fallback = 'en';
    private string   $langPath;

    /** @var array<string, array<string, string>> Loaded catalogues [locale][domain.key => value] */
    private array $catalogues = [];

    /** @var array<string, string[]> Fallback chains per locale */
    private array $fallbackChains = [
        'lg'  => ['sw', 'en'],
        'rw'  => ['fr', 'en'],
        'om'  => ['am', 'en'],
        'ti'  => ['am', 'en'],
        'so'  => ['ar', 'en'],
        'rn'  => ['fr', 'en'],
        'ar'  => ['en'],
        'am'  => ['en'],
        'fr'  => ['en'],
        'sw'  => ['en'],
        'en'  => [],
    ];

    private ?Database $db;
    private bool $intlAvailable;

    public function __construct(string $langPath, string $locale = 'en', ?Database $db = null)
    {
        $this->langPath      = rtrim($langPath, '/\\');
        $this->locale        = $locale;
        $this->db            = $db;
        $this->intlAvailable = extension_loaded('intl');
        self::$instance      = $this;
    }

    public static function getInstance(): static
    {
        if (self::$instance === null) {
            throw new \RuntimeException('Translator not initialised.');
        }
        return self::$instance;
    }

    // ── Core translation ──────────────────────────────────────────────────────

    /**
     * Translate a key with optional named parameters.
     *
     * @param string              $key     Format: 'domain.key' or just 'key' (uses 'common' domain)
     * @param array<string,mixed> $params  Named placeholder values: %name% → 'Jane'
     * @param string|null         $locale  Override locale for this call
     */
    public function t(string $key, array $params = [], ?string $locale = null): string
    {
        $locale ??= $this->locale;
        [$domain, $realKey] = $this->splitKey($key);

        $value = $this->resolve($domain, $realKey, $locale);

        // Navigation and shared labels are stored in common.php with their
        // dotted namespace (for example nav.dashboard), while feature
        // domains store only the suffix (for example login.title).
        if ($value === null && $domain !== 'common') {
            $value = $this->resolve('common', $key, $locale);
        }

        if ($value === null) {
            $this->logMissing($locale, $domain, $realKey);
            // Return the key itself as fallback display
            return $this->interpolate($realKey, $params);
        }

        return $this->interpolate($value, $params);
    }

    /**
     * CLDR-plural-aware translation.
     *
     * @param string              $key     Translation key (must have plural variants)
     * @param int|float           $n       The count determining plural form
     * @param array<string,mixed> $params  Named params; :count is added automatically
     */
    public function tn(string $key, int|float $n, array $params = [], ?string $locale = null): string
    {
        $locale ??= $this->locale;
        [$domain, $realKey] = $this->splitKey($key);

        $params[':count'] = $n;
        $params['%count%'] = $n;

        // Try locale-specific plural key first: key.one, key.other, key.few, etc.
        $form    = $this->pluralForm($locale, $n);
        $forms   = ['zero', 'one', 'two', 'few', 'many', 'other'];

        foreach (array_merge([$form], $forms) as $f) {
            $value = $this->resolve($domain, $realKey . '.' . $f, $locale);
            if ($value !== null) {
                return $this->interpolate($value, $params);
            }
        }

        // Fallback: non-plural key
        return $this->t($key, $params, $locale);
    }

    // ── Locale management ─────────────────────────────────────────────────────

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function isRtl(?string $locale = null): bool
    {
        $rtl = ['ar', 'he', 'fa', 'ur', 'so'];  // so has RTL script in Arabic context
        return in_array($locale ?? $this->locale, $rtl, true);
    }

    // ── Number / money / date formatting ─────────────────────────────────────

    /**
     * Format a number according to the current locale.
     */
    public function formatNumber(int|float $number, int $decimals = 0, ?string $locale = null): string
    {
        $locale ??= $this->locale;

        if ($this->intlAvailable) {
            $fmt = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
            $fmt->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);
            return $fmt->format($number);
        }

        // Pure PHP fallback
        $config = $this->localeNumberConfig($locale);
        return number_format($number, $decimals, $config['dec'], $config['thou']);
    }

    /**
     * Format money from minor units (integers).
     *
     * @param int    $minor        Amount in minor currency units (e.g. cents)
     * @param string $currencyCode ISO 4217 code
     * @param int    $decimals     Number of decimal places for the currency
     */
    public function formatMoney(int $minor, string $currencyCode, int $decimals = 2, ?string $locale = null): string
    {
        $locale ??= $this->locale;
        $amount  = $decimals > 0 ? $minor / (10 ** $decimals) : $minor;

        if ($this->intlAvailable) {
            $fmt = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
            return $fmt->formatCurrency($amount, $currencyCode);
        }

        // Pure PHP fallback
        $config   = $this->localeNumberConfig($locale);
        $symbols  = ['KES' => 'KSh', 'UGX' => 'USh', 'TZS' => 'TSh', 'RWF' => 'RF', 'ETB' => 'Br'];
        $symbol   = $symbols[$currencyCode] ?? $currencyCode;
        $formatted = number_format($amount, $decimals, $config['dec'], $config['thou']);
        return $symbol . ' ' . $formatted;
    }

    /**
     * Format a date string or timestamp.
     */
    public function formatDate(string|int $date, string $format = 'medium', ?string $locale = null): string
    {
        $locale ??= $this->locale;
        $ts = is_int($date) ? $date : strtotime($date);

        if ($this->intlAvailable) {
            $styles = [
                'short'  => \IntlDateFormatter::SHORT,
                'medium' => \IntlDateFormatter::MEDIUM,
                'long'   => \IntlDateFormatter::LONG,
                'full'   => \IntlDateFormatter::FULL,
            ];
            $fmt = new \IntlDateFormatter(
                $locale,
                $styles[$format] ?? \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::NONE
            );
            return $fmt->format($ts) ?: date('Y-m-d', $ts);
        }

        return date('d/m/Y', $ts);
    }

    // ── Internal helpers ──────────────────────────────────────────────────────

    private function splitKey(string $key): array
    {
        if (str_contains($key, '.')) {
            [$domain, $rest] = explode('.', $key, 2);
            return [$domain, $rest];
        }
        return ['common', $key];
    }

    private function resolve(string $domain, string $key, string $locale): ?string
    {
        $chain = array_merge([$locale], $this->fallbackChains[$locale] ?? ['en']);

        foreach ($chain as $loc) {
            $this->loadCatalogue($loc, $domain);
            $cacheKey = "{$loc}.{$domain}";
            if (isset($this->catalogues[$cacheKey][$key])) {
                return (string) $this->catalogues[$cacheKey][$key];
            }
        }

        return null;
    }

    private function loadCatalogue(string $locale, string $domain): void
    {
        $cacheKey = "{$locale}.{$domain}";
        if (isset($this->catalogues[$cacheKey])) {
            return;
        }

        $file = $this->langPath . "/{$locale}/{$domain}.php";
        $this->catalogues[$cacheKey] = file_exists($file) ? (require $file) : [];
    }

    private function interpolate(string $string, array $params): string
    {
        if (empty($params)) {
            return $string;
        }

        $search  = [];
        $replace = [];

        foreach ($params as $k => $v) {
            // Support :key, %key%, and {key} placeholder styles
            $search[]  = ':' . $k;
            $replace[] = (string) $v;
            $search[]  = '%' . $k . '%';
            $replace[] = (string) $v;
            $search[]  = '{' . $k . '}';
            $replace[] = (string) $v;
        }

        return str_replace($search, $replace, $string);
    }

    private function pluralForm(string $locale, int|float $n): string
    {
        $n = abs($n);

        return match (true) {
            // English, Swahili, and most others: one/other
            in_array($locale, ['en', 'sw', 'lg', 'rw', 'so', 'om', 'ti']) =>
                $n === 1 ? 'one' : 'other',

            // French: 0 and 1 both use 'one'
            in_array($locale, ['fr', 'rn']) =>
                $n <= 1 ? 'one' : 'other',

            // Amharic: uses 'one' for n=1
            $locale === 'am' => $n === 1 ? 'one' : 'other',

            // Arabic: complex (zero, one, two, few, many, other)
            $locale === 'ar' => match (true) {
                $n === 0                          => 'zero',
                $n === 1                          => 'one',
                $n === 2                          => 'two',
                ($n % 100 >= 3 && $n % 100 <= 10) => 'few',
                ($n % 100 >= 11)                  => 'many',
                default                           => 'other',
            },

            default => $n === 1 ? 'one' : 'other',
        };
    }

    private function localeNumberConfig(string $locale): array
    {
        // French, Kinyarwanda use comma decimal, period thousands
        if (in_array($locale, ['fr', 'rw', 'rn'], true)) {
            return ['dec' => ',', 'thou' => '.'];
        }
        return ['dec' => '.', 'thou' => ','];
    }

    private function logMissing(string $locale, string $domain, string $key): void
    {
        if ($this->db === null) {
            return;
        }
        try {
            $this->db->statement(
                "INSERT IGNORE INTO translations_missing_log (locale_code, domain, `key`) VALUES (?, ?, ?)",
                [$locale, $domain, $key]
            );
        } catch (\Throwable) {
            // Never let logging break a page render
        }
    }
}
