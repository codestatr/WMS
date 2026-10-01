<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * PlusCode — Open Location Code (OLC) encoder/decoder.
 *
 * Pure PHP implementation — NO external API, NO network calls.
 * Based on the Open Location Code specification v1.0.
 * Reference: https://github.com/google/open-location-code
 *
 * Usage:
 *   $code = PlusCode::encode(lat: -1.2921, lng: 36.8219);    // "6GCRJG27+39"
 *   [$lat, $lng] = PlusCode::decode("6GCRJG27+39");           // [-1.29207…, 36.82185…]
 *   $isValid = PlusCode::isValid("6GCRJG27+39");              // true
 */
final class PlusCode
{
    // OLC alphabet — 20 characters, no vowels to avoid accidental words
    private const ALPHABET     = '23456789CFGHJMPQRVWX';
    private const ALPHABET_LEN = 20;
    private const PAIR_LEN     = 10;  // code pairs (8 digits + '+' + separator)
    private const GRID_LEN     = 5;   // extra precision digits
    private const GRID_ROWS    = 5;
    private const GRID_COLS    = 4;
    private const CODE_LEN     = 10;  // standard full-code length (excluding '+')
    private const SEPARATOR    = '+';
    private const SEPARATOR_POS = 8;
    private const PADDING      = '0';

    // Degrees covered by a full pair and a sub-grid row/col
    private const LAT_MAX  = 90.0;
    private const LNG_MAX  = 180.0;

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Encode latitude/longitude to a Plus Code.
     *
     * @param float $lat       Latitude  -90 … +90
     * @param float $lng       Longitude -180 … +180
     * @param int   $codeLen   Number of significant digits (8 = ~14m, 10 = ~3m, 11 = ~1m)
     * @return string          Plus Code string with '+' separator (e.g. "6GCRJG27+39")
     */
    public static function encode(float $lat, float $lng, int $codeLen = self::CODE_LEN): string
    {
        if ($codeLen < 2 || ($codeLen < 10 && $codeLen % 2 !== 0)) {
            throw new \InvalidArgumentException("Code length must be even and ≥ 2, or ≥ 10.");
        }

        // Clip latitude, normalise longitude
        $lat = max(-self::LAT_MAX, min(self::LAT_MAX, $lat));
        $lng = ($lng >= self::LNG_MAX) ? self::LNG_MAX - 1e-10 : $lng;
        while ($lng < -self::LNG_MAX) $lng += 360;
        while ($lng >= self::LNG_MAX) $lng -= 360;

        // Work in positive integer space
        $latVal = (int) round(($lat + self::LAT_MAX)  * 8000 * self::ALPHABET_LEN);
        $lngVal = (int) round(($lng + self::LNG_MAX) * 8000 * self::ALPHABET_LEN);

        $code       = '';
        $digits     = 0;
        $gridCode   = '';

        // First 10 digits: 5 pairs of (lat, lng)
        while ($digits < self::PAIR_LEN) {
            if ($digits === 0) {
                // Highest-order pair uses div 20^4 = 160000
                $divisor = (int) (self::ALPHABET_LEN ** 4);
            } elseif ($digits === 2) {
                $divisor = (int) (self::ALPHABET_LEN ** 3);
            } elseif ($digits === 4) {
                $divisor = (int) (self::ALPHABET_LEN ** 2);
            } elseif ($digits === 6) {
                $divisor = self::ALPHABET_LEN;
            } else {
                $divisor = 1;
            }

            $latDigit = (int) ($latVal / $divisor) % self::ALPHABET_LEN;
            $lngDigit = (int) ($lngVal / $divisor) % self::ALPHABET_LEN;

            $code .= self::ALPHABET[$latDigit] . self::ALPHABET[$lngDigit];
            $digits += 2;

            if ($digits === self::SEPARATOR_POS) {
                $code .= self::SEPARATOR;
            }
        }

        if ($codeLen <= self::PAIR_LEN) {
            // Pad with '0' if shorter than 8 digits
            while (strlen(str_replace(self::SEPARATOR, '', $code)) < self::SEPARATOR_POS) {
                $code = substr_replace($code, self::PADDING, strlen($code) - 1, 0);
            }
            return strtoupper($code);
        }

        // Remaining digits use a 5×4 sub-grid
        $latVal = (int) round(($lat + self::LAT_MAX)  * 20 ** 5);
        $lngVal = (int) round(($lng + self::LNG_MAX) * 20 ** 5);

        $latRemain = $latVal % (self::GRID_ROWS * self::GRID_COLS);
        $lngRemain = $lngVal % (self::GRID_ROWS * self::GRID_COLS);

        for ($i = 0; $i < min($codeLen - self::PAIR_LEN, self::GRID_LEN); $i++) {
            $row = (int) ($latRemain / self::GRID_COLS) % self::GRID_ROWS;
            $col = $lngRemain % self::GRID_COLS;
            $gridCode .= self::ALPHABET[$row * self::GRID_COLS + $col];
            $latRemain = (int) ($latRemain * self::GRID_ROWS) % (self::GRID_ROWS * self::GRID_COLS);
            $lngRemain = (int) ($lngRemain * self::GRID_COLS) % (self::GRID_ROWS * self::GRID_COLS);
        }

        return strtoupper($code . $gridCode);
    }

    /**
     * Decode a Plus Code to the centre [lat, lng] of the code area.
     *
     * @param  string $code  Full or shortened Plus Code
     * @return array{0: float, 1: float}  [latitude, longitude]
     * @throws \InvalidArgumentException  on invalid code
     */
    public static function decode(string $code): array
    {
        $clean = self::normalise($code);

        if (!self::isValidFull($clean)) {
            throw new \InvalidArgumentException("Invalid Plus Code: \"{$code}\"");
        }

        // Strip separator and padding
        $clean   = str_replace(self::SEPARATOR, '', $clean);
        $clean   = rtrim($clean, self::PADDING);

        $latLo   = -self::LAT_MAX;
        $lngLo   = -self::LNG_MAX;
        $latStep = self::LAT_MAX * 2;
        $lngStep = self::LNG_MAX * 2;

        $digits = strlen($clean);

        for ($i = 0; $i < min($digits, self::PAIR_LEN); $i += 2) {
            $latStep /= self::ALPHABET_LEN;
            $lngStep /= self::ALPHABET_LEN;
            $latLo   += strpos(self::ALPHABET, $clean[$i])     * $latStep;
            $lngLo   += strpos(self::ALPHABET, $clean[$i + 1]) * $lngStep;
        }

        if ($digits > self::PAIR_LEN) {
            $gridLat  = self::GRID_ROWS;
            $gridLng  = self::GRID_COLS;

            for ($i = self::PAIR_LEN; $i < $digits; $i++) {
                $latStep /= self::GRID_ROWS;
                $lngStep /= self::GRID_COLS;
                $idx      = strpos(self::ALPHABET, $clean[$i]);
                $row      = (int) ($idx / self::GRID_COLS);
                $col      = $idx % self::GRID_COLS;
                $latLo   += $row * $latStep;
                $lngLo   += $col * $lngStep;
            }
        }

        $lat = round($latLo + $latStep / 2, 9);
        $lng = round($lngLo + $lngStep / 2, 9);

        return [$lat, $lng];
    }

    /**
     * Check if a string is a syntactically valid full Plus Code.
     */
    public static function isValid(string $code): bool
    {
        return self::isValidFull(self::normalise($code));
    }

    /**
     * Shorten a full Plus Code relative to a reference point.
     * Removes up to 4 leading characters if the reference is within ~0.4° lat/lng.
     */
    public static function shorten(string $code, float $refLat, float $refLng): string
    {
        if (!self::isValid($code)) {
            throw new \InvalidArgumentException("Invalid Plus Code: \"{$code}\"");
        }

        [$cLat, $cLng] = self::decode($code);
        $latDiff = abs($refLat - $cLat);
        $lngDiff = abs($refLng - $cLng);

        if ($latDiff < 0.25 && $lngDiff < 0.25) {
            // Can remove 4 leading characters + separator
            return substr($code, self::SEPARATOR_POS - 2);
        }
        if ($latDiff < 2.5 && $lngDiff < 2.5) {
            return substr($code, self::SEPARATOR_POS - 4);
        }
        return $code;
    }

    /**
     * Recover a shortened Plus Code using a reference lat/lng.
     */
    public static function recover(string $shortCode, float $refLat, float $refLng): string
    {
        $clean     = strtoupper(trim($shortCode));
        $sepIdx    = strpos($clean, self::SEPARATOR);

        if ($sepIdx !== false && $sepIdx >= self::SEPARATOR_POS) {
            // Already full code
            return $clean;
        }

        // Determine how many pairs were removed
        $numPad   = $sepIdx === false ? 4 : (self::SEPARATOR_POS - $sepIdx);
        $resolution = 20 ** (2 - (int) ($numPad / 2));

        $areaLat  = floor($refLat / $resolution) * $resolution;
        $areaLng  = floor($refLng / $resolution) * $resolution;
        $prefix   = self::encode($areaLat, $areaLng);
        $full     = substr($prefix, 0, $numPad) . $clean;

        // Adjust if the recovered code is too far from the reference
        [$cLat, $cLng] = self::decode($full);
        if (abs($refLat - $cLat) > ($resolution / 2)) {
            $areaLat += ($refLat > $cLat) ? $resolution : -$resolution;
            $prefix   = self::encode($areaLat, $areaLng);
            $full     = substr($prefix, 0, $numPad) . $clean;
        }
        if (abs($refLng - $cLng) > ($resolution / 2)) {
            $areaLng += ($refLng > $cLng) ? $resolution : -$resolution;
            $prefix   = self::encode($areaLat, $areaLng);
            $full     = substr($prefix, 0, $numPad) . $clean;
        }

        return $full;
    }

    // ── Internal helpers ──────────────────────────────────────────────────────

    private static function normalise(string $code): string
    {
        return strtoupper(trim($code));
    }

    private static function isValidFull(string $code): bool
    {
        if (strlen($code) < 8) {
            return false;
        }

        $sepPos = strpos($code, self::SEPARATOR);
        if ($sepPos === false || $sepPos !== self::SEPARATOR_POS) {
            return false;
        }

        $clean = str_replace(self::SEPARATOR, '', $code);

        foreach (str_split($clean) as $char) {
            if ($char !== self::PADDING && strpos(self::ALPHABET, $char) === false) {
                return false;
            }
        }

        return true;
    }
}
