<?php

declare(strict_types=1);

namespace App\Services;

/**
 * SmsEncodingService — GSM-7 vs UCS-2 detection, segment counts, cost estimates.
 *
 * GSM-7:
 *   Single segment : 160 chars
 *   Multi-segment  : 153 chars per segment (UDH header uses 7 chars)
 *
 * UCS-2 (any non-GSM-7 character triggers this — including Arabic, Amharic, etc.):
 *   Single segment : 70 chars
 *   Multi-segment  : 67 chars per segment
 *
 * Extended GSM-7 characters (€, [, ], {, }, \, ^, |, ~) count as 2 chars each.
 *
 * NEVER truncate silently — callers must check segment count and decide.
 */
class SmsEncodingService
{
    public const ENCODING_GSM7 = 'gsm7';
    public const ENCODING_UCS2 = 'ucs2';

    // Standard GSM-7 alphabet (stored as a method to avoid constant expression restrictions)
    private static function gsm7Basic(): string
    {
        return "@\xC2\xA3\$\xC2\xA5\xC3\xA8\xC3\xA9\xC3\xB9\xC3\xAC\xC3\xB2\xC3\x87\n\xC3\x98\xC3\xB8\r\xC3\x85\xC3\xA5\xCE\x94_\xCE\xA6\xCE\x93\xCE\x9B\xCE\xA9\xCE\xA0\xCE\xA8\xCE\xA3\xCE\x98\xCE\x9E\xC3\x86\xC3\xA6\xC3\x9F\xC3\x89 !\"#\xC2\xA4%&'()*+,-./0123456789:;<=>?\xC2\xA1ABCDEFGHIJKLMNOPQRSTUVWXYZ\xC3\x84\xC3\x96\xC3\x91\xC3\x9C\xC2\xA7\xC2\xBFabcdefghijklmnopqrstuvwxyz\xC3\xA4\xC3\xB6\xC3\xB1\xC3\xBC\xC3\xA0";
    }

    // Extended GSM-7 characters (each counts as 2 chars)
    private const GSM7_EXTENDED = ['€', '[', ']', '{', '}', '\\', '^', '|', '~'];

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Detect whether a string needs GSM-7 or UCS-2 encoding.
     */
    public static function detect(string $text): string
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        foreach ((array) $chars as $char) {
            if (!str_contains(self::gsm7Basic(), $char) && !in_array($char, self::GSM7_EXTENDED, true)) {
                return self::ENCODING_UCS2;
            }
        }
        return self::ENCODING_GSM7;
    }

    /**
     * Count the effective character length for billing / segment calculation.
     * Extended GSM-7 chars count as 2.
     */
    public static function charCount(string $text): int
    {
        $encoding = self::detect($text);
        if ($encoding === self::ENCODING_UCS2) {
            return mb_strlen($text, 'UTF-8');
        }

        // GSM-7: count extended chars as 2
        $count = 0;
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        foreach ((array) $chars as $char) {
            $count += in_array($char, self::GSM7_EXTENDED, true) ? 2 : 1;
        }
        return $count;
    }

    /**
     * Calculate the number of SMS segments required.
     */
    public static function segmentCount(string $text): int
    {
        $encoding = self::detect($text);
        $length   = self::charCount($text);

        if ($encoding === self::ENCODING_UCS2) {
            if ($length <= 70) return 1;
            return (int) ceil($length / 67);
        }

        // GSM-7
        if ($length <= 160) return 1;
        return (int) ceil($length / 153);
    }

    /**
     * Maximum characters that fit in a given number of segments.
     */
    public static function maxCharsForSegments(int $segments, string $encoding = self::ENCODING_GSM7): int
    {
        if ($segments === 1) {
            return $encoding === self::ENCODING_UCS2 ? 70 : 160;
        }
        return $encoding === self::ENCODING_UCS2
            ? $segments * 67
            : $segments * 153;
    }

    /**
     * Split a long message into segments of the correct size.
     * Splits on word boundaries where possible.
     *
     * @return string[]
     */
    public static function split(string $text, int $maxSegments = 3): array
    {
        $encoding = self::detect($text);
        $maxLen   = self::maxCharsForSegments($maxSegments, $encoding);

        if (self::charCount($text) <= $maxLen) {
            return [$text];
        }

        $parts = [];
        $words = explode(' ', $text);
        $chunk = '';

        foreach ($words as $word) {
            $test = $chunk === '' ? $word : $chunk . ' ' . $word;
            if (self::charCount($test) > ($maxSegments === 1 ? $maxLen : ($encoding === self::ENCODING_UCS2 ? 67 : 153))) {
                $parts[] = $chunk;
                $chunk   = $word;
            } else {
                $chunk = $test;
            }
        }
        if ($chunk !== '') {
            $parts[] = $chunk;
        }

        return array_values(array_filter($parts));
    }

    /**
     * Estimate cost in minor currency units for a batch of messages.
     * Cost per segment must be provided by the caller from tenant configuration.
     *
     * @param  string[] $messages
     * @param  int      $costPerSegmentMinor   e.g. 300 = KES 3.00 per segment
     * @return array{total_segments: int, total_cost_minor: int, messages: int}
     */
    public static function estimateCost(array $messages, int $costPerSegmentMinor): array
    {
        $totalSegments = 0;
        foreach ($messages as $msg) {
            $totalSegments += self::segmentCount($msg);
        }
        return [
            'total_segments'   => $totalSegments,
            'total_cost_minor' => $totalSegments * $costPerSegmentMinor,
            'messages'         => count($messages),
        ];
    }

    /**
     * Return a human-readable summary for admin UI / template editor.
     */
    public static function info(string $text): array
    {
        $encoding = self::detect($text);
        $chars    = self::charCount($text);
        $segments = self::segmentCount($text);

        return [
            'encoding'       => $encoding,
            'length'         => $chars,
            'segments'       => $segments,
            'char_count'     => $chars,
            'segment_count'  => $segments,
            'max_single'     => $encoding === self::ENCODING_UCS2 ? 70 : 160,
            'chars_per_multi'=> $encoding === self::ENCODING_UCS2 ? 67 : 153,
            'has_extended'   => $encoding === self::ENCODING_GSM7
                && !empty(array_filter(
                    preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [],
                    fn($c) => in_array($c, self::GSM7_EXTENDED, true)
                )),
        ];
    }
}
