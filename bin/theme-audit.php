#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Theme Audit Tool
 *
 * Checks:
 *  1. WCAG AA contrast ratio for every semantic token pair (4.5:1 text, 3:1 UI)
 *  2. Absence of hard-coded hex colour literals in view/PHP/JS files
 *     (outside the designated theme files)
 *
 * Usage:
 *   php bin/theme-audit.php               # light + dark + custom palette
 *   php bin/theme-audit.php --no-custom   # skip custom palette check
 *
 * Exit codes:
 *   0 = all checks pass
 *   1 = violations found
 */

require dirname(__DIR__) . '/bootstrap/app.php';

$args       = array_slice($argv, 1);
$unknownArgs = array_values(array_diff($args, ['--no-custom']));
if ($unknownArgs) {
    fwrite(STDERR, 'Unsupported option: ' . implode(', ', $unknownArgs) . "\nUsage: php bin/theme-audit.php [--no-custom]\n");
    exit(2);
}
$noCustom   = in_array('--no-custom', $args);
$violations = [];
$warnings   = [];

// ── Colour definitions ────────────────────────────────────────────────────────

/**
 * Brand scale (hex values matching tailwind.config.js / app.css)
 */
const BRAND = [
    '50'  => '#F8FAFC',
    '100' => '#F1F5F9',
    '200' => '#E2E8F0',
    '300' => '#94A3B8',
    '400' => '#64748B',
    '500' => '#475569',
    '600' => '#334155',
    '700' => '#1E293B',
    '800' => '#0F172A',
    '900' => '#020617',
    '950' => '#0F172A',
];

/**
 * Semantic tokens — [mode => [token => hex]]
 */
const TOKENS = [
    'light' => [
        '--bg'                  => '#F8FAFC',
        '--surface'             => '#FFFFFF',
        '--surface-tint'        => '#F1F5F9',
        '--text'                => '#0F172A',
        '--text-muted'          => '#475569',
        '--primary'             => '#0F172A',
        '--on-primary'          => '#FFFFFF',
        '--primary-hover'       => '#1E293B',
        '--link'                => '#0F172A',
        '--focus-ring'          => '#475569',
        '--input-border'        => '#64748B',
        '--sidebar-bg'          => '#14532D',
        '--sidebar-text'        => '#FFFFFF',
    ],
    'dark' => [
        '--bg'                  => '#181A17',
        '--surface'             => '#20231F',
        '--surface-tint'        => '#292D27',
        '--text'                => '#F1F1E9',
        '--text-muted'          => '#C4C7BC',
        '--primary'             => '#F1F1E9',
        '--on-primary'          => '#20231F',
        '--primary-hover'       => '#D8DCCF',
        '--link'                => '#DDE8D7',
        '--focus-ring'          => '#D4E4CB',
        '--input-border'        => '#72796E',
        '--sidebar-bg'          => '#183D2B',
        '--sidebar-text'        => '#FFFFFF',
    ],
];

/**
 * Pairs to check: [foreground_token, background_token, min_ratio, label]
 */
const CONTRAST_PAIRS = [
    // Text on backgrounds (4.5:1 required — WCAG AA small text)
    ['--text',       '--bg',             4.5,  'body text on page bg'],
    ['--text',       '--surface',        4.5,  'body text on surface'],
    ['--text',       '--surface-tint',   4.5,  'body text on tint panel'],
    ['--text-muted', '--bg',             4.5,  'muted text on page bg'],
    ['--text-muted', '--surface',        4.5,  'muted text on surface'],
    ['--on-primary', '--primary',        4.5,  'on-primary text on primary button'],
    ['--link',       '--bg',             4.5,  'link on page bg'],
    ['--sidebar-text','--sidebar-bg',    4.5,  'sidebar text on sidebar bg'],
    // UI components (3:1 required — WCAG AA for large text, icons, borders)
    ['--input-border','--bg',            3.0,  'input border on page bg'],
    ['--focus-ring',  '--bg',            3.0,  'focus ring on page bg'],
    ['--primary',     '--bg',            3.0,  'primary colour on bg (large text/icon)'],
];

// ── Contrast calculation ───────────────────────────────────────────────────────

function hexToRgb(string $hex): array
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    }
    return [
        hexdec(substr($hex, 0, 2)),
        hexdec(substr($hex, 2, 2)),
        hexdec(substr($hex, 4, 2)),
    ];
}

function relativeLuminance(string $hex): float
{
    [$r, $g, $b] = hexToRgb($hex);
    $rgb = array_map(function (int $c): float {
        $s = $c / 255;
        return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
    }, [$r, $g, $b]);
    return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
}

function contrastRatio(string $hex1, string $hex2): float
{
    $l1 = relativeLuminance($hex1);
    $l2 = relativeLuminance($hex2);
    $lighter = max($l1, $l2);
    $darker  = min($l1, $l2);
    return ($lighter + 0.05) / ($darker + 0.05);
}

// ── Run contrast checks ───────────────────────────────────────────────────────

function checkPairs(array $tokens, string $mode): array
{
    $fails = [];
    foreach (CONTRAST_PAIRS as [$fg, $bg, $min, $label]) {
        if (!isset($tokens[$fg], $tokens[$bg])) continue;
        $ratio = contrastRatio($tokens[$fg], $tokens[$bg]);
        if ($ratio < $min) {
            $fails[] = sprintf(
                '[%s] %s — %s on %s: ratio %.2f:1 (need %.1f:1)  fg=%s  bg=%s',
                strtoupper($mode), $label, $fg, $bg,
                $ratio, $min, $tokens[$fg], $tokens[$bg]
            );
        }
    }
    return $fails;
}

echo "\n\033[1mTheme Audit\033[0m - East Africa WMS (primary #0F172A)\n";
echo str_repeat('─', 72) . "\n\n";

foreach (['light', 'dark'] as $mode) {
    echo "\033[1m{$mode} mode\033[0m\n";
    $fails = checkPairs(TOKENS[$mode], $mode);
    if (empty($fails)) {
        echo "  \033[32m✓ All contrast pairs pass\033[0m\n";
    } else {
        foreach ($fails as $f) {
            echo "  \033[31m✗ {$f}\033[0m\n";
            $violations[] = $f;
        }
    }
}

// ── Custom tenant palette check ────────────────────────────────────────────────
if (!$noCustom) {
    echo "\n\033[1mCustom tenant palette (simulated — primary #1D4ED8 blue)\033[0m\n";
    // Simulate a tenant overriding to a mid-blue; auto-darkened rule requires white-on-primary ≥ 4.5:1
    $testPrimary    = '#1D4ED8';
    $testOnPrimary  = '#FFFFFF';
    $ratio          = contrastRatio($testOnPrimary, $testPrimary);
    if ($ratio >= 4.5) {
        echo "  \033[32m✓ White on {$testPrimary}: ratio " . round($ratio, 2) . ":1 — passes\033[0m\n";
    } else {
        $msg = "White on custom primary {$testPrimary}: ratio " . round($ratio, 2) . ":1 < 4.5:1";
        echo "  \033[31m✗ {$msg}\033[0m\n";
        $violations[] = $msg;
    }
}

// ── Hard-coded colour literal scan ────────────────────────────────────────────

echo "\n\033[1mScanning for hard-coded hex colour literals...\033[0m\n";

// Files where colour literals ARE allowed
const ALLOWED_COLOUR_FILES = [
    'tailwind.config.js',
    'public/css/app.css',
    'app/Helpers/functions.php',
    'bin/theme-audit.php',
    'docs/THEME.md',
];

// Regex: 6-digit hex colours (#RRGGBB) in source files
$hexPattern = '/#(?:[0-9A-Fa-f]{6}|[0-9A-Fa-f]{3})\b/';

$scanDirs = [
    base_path('app/Views'),
    base_path('app/Controllers'),
    base_path('app/Services'),
    base_path('public/js'),
];

$scanExtensions = ['php', 'js', 'html'];

$colourViolations = [];

foreach ($scanDirs as $dir) {
    if (!is_dir($dir)) continue;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
    foreach ($iterator as $file) {
        if (!$file->isFile()) continue;
        if (!in_array($file->getExtension(), $scanExtensions)) continue;

        // Check if file is in the allowed list
        $relativePath = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname());
        $relativePath = str_replace('\\', '/', $relativePath);
        foreach (ALLOWED_COLOUR_FILES as $allowed) {
            if (str_ends_with($relativePath, $allowed)) continue 2;
        }

        $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES);
        foreach ($lines as $lineNo => $line) {
            // Skip comment lines
            if (preg_match('/^\s*(\/\/|\/\*|\*|#)/', $line)) continue;
            if (preg_match_all($hexPattern, $line, $matches)) {
                foreach ($matches[0] as $hex) {
                    $colourViolations[] = sprintf(
                        '%s:%d — hard-coded colour literal %s',
                        $relativePath, $lineNo + 1, $hex
                    );
                }
            }
        }
    }
}

if (empty($colourViolations)) {
    echo "  \033[32m✓ No hard-coded colour literals found outside theme files\033[0m\n";
} else {
    foreach ($colourViolations as $v) {
        echo "  \033[31m✗ {$v}\033[0m\n";
        $violations[] = $v;
    }
}

// ── Summary ────────────────────────────────────────────────────────────────────

echo "\n" . str_repeat('─', 72) . "\n";

if (empty($violations)) {
    echo "\033[1;32m✓ Theme audit PASSED — 0 violations\033[0m\n\n";
    exit(0);
} else {
    echo "\033[1;31m✗ Theme audit FAILED — " . count($violations) . " violation(s)\033[0m\n\n";
    exit(1);
}
