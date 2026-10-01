<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * MsisdnHelper
 *
 * Normalises, validates, masks, and detects networks for East African MSISDNs.
 * Operates from country pack phone rules — no hardcoded logic per country.
 *
 * All public methods return null on invalid input rather than throwing.
 */
class MsisdnHelper
{
    /** @var array<string, array> Country phone configs from country packs */
    private array $configs = [];

    public function __construct(array $countryConfigs = [])
    {
        foreach ($countryConfigs as $iso2 => $config) {
            if (isset($config['phone'])) {
                $this->configs[strtoupper($iso2)] = $config['phone'];
            }
        }
    }

    /**
     * Normalise a phone number to E.164 format.
     *
     * Handles:
     *  - Local format with leading 0:  0722123456 → +254722123456
     *  - E.164 without +: 254722123456 → +254722123456
     *  - Already E.164: +254722123456 → +254722123456
     *
     * @param string $phone  Raw input
     * @param string $iso2   Country context (KE, UG, TZ, …)
     * @return string|null   E.164 string (e.g. +254722123456) or null if invalid
     */
    public function normalize(string $phone, string $iso2 = 'KE'): ?string
    {
        $cfg = $this->configs[strtoupper($iso2)] ?? null;
        if ($cfg === null) {
            return null;
        }

        // Strip all non-digit characters except leading +
        $cleaned = preg_replace('/[^\d+]/', '', trim($phone));
        if (!$cleaned) {
            return null;
        }

        $e164prefix = $cfg['e164_prefix'];  // e.g. '254'

        if (str_starts_with($cleaned, '+')) {
            // Already E.164-ish
            $digits = ltrim($cleaned, '+');
        } elseif (str_starts_with($cleaned, $e164prefix)) {
            // Country code present, no +
            $digits = $cleaned;
        } elseif (str_starts_with($cleaned, $cfg['local_prefix'] ?? '0')) {
            // Local format, strip leading 0 and prepend country code
            $digits = $e164prefix . substr($cleaned, strlen($cfg['local_prefix'] ?? '0'));
        } else {
            // Assume country code missing; prepend it
            $digits = $e164prefix . $cleaned;
        }

        $e164 = '+' . $digits;

        // Validate length (most East African numbers: +XXX + 9 digits = 12-13 total chars)
        if (strlen($e164) < 11 || strlen($e164) > 16) {
            return null;
        }

        return $e164;
    }

    /**
     * Validate an E.164 phone against the country's known prefix list.
     *
     * @return bool  true if the number looks valid for the given country
     */
    public function validate(string $e164, string $iso2 = 'KE'): bool
    {
        $cfg = $this->configs[strtoupper($iso2)] ?? null;
        if ($cfg === null || empty($cfg['valid_mobile_prefixes'])) {
            // No prefix list — accept any structurally valid E.164 for this country
            return str_starts_with($e164, '+' . $cfg['e164_prefix']);
        }

        $stripped = ltrim($e164, '+');
        $national = substr($stripped, strlen($cfg['e164_prefix']));

        foreach ($cfg['valid_mobile_prefixes'] as $prefix) {
            if (str_starts_with($national, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mask a phone number for display.
     * Example: +254722123456 → 0722****456 (shows first 4 and last 3 local digits)
     */
    public function mask(string $e164, string $iso2 = 'KE'): string
    {
        $cfg = $this->configs[strtoupper($iso2)] ?? null;
        if ($cfg === null) {
            // Generic mask: show first 4 and last 3 characters
            return substr($e164, 0, 4) . str_repeat('*', max(0, strlen($e164) - 7)) . substr($e164, -3);
        }

        $stripped = ltrim($e164, '+');
        $national = substr($stripped, strlen($cfg['e164_prefix']));

        // Show first 4 digits of national number + **** + last 3
        $visible_start = min(4, strlen($national));
        $visible_end   = min(3, strlen($national));
        $maskLen       = max(0, strlen($national) - $visible_start - $visible_end);

        return '+' . $cfg['e164_prefix']
            . substr($national, 0, $visible_start)
            . str_repeat('*', $maskLen)
            . substr($national, -$visible_end);
    }

    /**
     * Format for display (e.g. 0722 123 456).
     */
    public function display(string $e164, string $iso2 = 'KE'): string
    {
        $cfg = $this->configs[strtoupper($iso2)] ?? null;
        if ($cfg === null) {
            return $e164;
        }

        $stripped = ltrim($e164, '+');
        $national = $cfg['local_prefix'] . substr($stripped, strlen($cfg['e164_prefix']));

        // Apply display format pattern (X = wildcard digit)
        $pattern = $cfg['display_format'] ?? '#### ### ###';
        $result  = '';
        $i       = 0;

        foreach (str_split($pattern) as $char) {
            if ($char === '#') {
                $result .= $national[$i++] ?? '';
            } else {
                $result .= $char;
            }
        }

        return trim($result);
    }

    /**
     * Best-effort network detection based on prefix.
     * Returns a network slug or 'unknown'.
     *
     * [VERIFY] prefix-to-network mapping against current regulatory data.
     */
    public function detectNetwork(string $e164, string $iso2 = 'KE'): string
    {
        $networkPrefixes = [
            'KE' => [
                'safaricom' => ['701','702','703','704','705','706','707','708','709',
                                '710','711','712','713','714','715','716','717','718','719',
                                '720','721','722','723','724','725','726','727','728','729'],
                'airtel'    => ['733','734','735','736','737','738','739',
                                '740','741','742','743','745','746','748'],
                'telkom'    => ['770','771','772','773','774','775','776','777','778','779'],
            ],
            // [VERIFY] UG, TZ, RW network prefixes — add from regulatory sources
        ];

        $cfg = $this->configs[strtoupper($iso2)] ?? null;
        if ($cfg === null) {
            return 'unknown';
        }

        $stripped = ltrim($e164, '+');
        $national = substr($stripped, strlen($cfg['e164_prefix']));

        $isoNetworks = $networkPrefixes[strtoupper($iso2)] ?? [];
        foreach ($isoNetworks as $network => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($national, $prefix)) {
                    return $network;
                }
            }
        }

        return 'unknown';
    }
}
