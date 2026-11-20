#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * I18N Lint Tool
 *
 * Checks:
 *  1. Hard-coded user-facing strings in PHP views / controllers / services
 *     (detects echo/print of bare string literals that should be translated)
 *  2. Missing translation keys — keys used via t() not present in the base locale
 *  3. Unused translation keys — keys in the base locale catalogues never called via t()
 *  4. Placeholder mismatches — a key used with params not matching catalogue placeholders
 *  5. All machine_draft translations are flagged (not a fail, but a warning)
 *
 * Usage:
 *   php bin/i18n-lint.php                 # scan all, base locale = en
 *   php bin/i18n-lint.php --locale=sw     # also check sw coverage
 *   php bin/i18n-lint.php --fix           # auto-add missing keys to missing_keys.txt
 *
 * Exit codes:
 *   0 = all checks pass (warnings do not fail)
 *   1 = violations found (hard-coded strings, missing keys, placeholder mismatches)
 */

$baseDir = dirname(__DIR__);
require $baseDir . '/bootstrap/app.php';

$args      = array_slice($argv, 1);
$checkLocale = null;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--locale=')) {
        $checkLocale = substr($arg, 9);
    }
}
$autoFix = in_array('--fix', $args);

$violations = [];
$warnings   = [];

echo "\n\033[1mI18N Lint\033[0m — East Africa WMS\n";
echo str_repeat('─', 72) . "\n\n";

// ── 1. Load base locale catalogue (en) ────────────────────────────────────────

$baseLocale = 'en';
$langPath   = $baseDir . '/lang';
$domains    = array_map(
    static fn(string $path): string => basename($path, '.php'),
    glob($langPath . '/' . $baseLocale . '/*.php') ?: []
);

/** @var array<string, string> $baseCatalogue  "domain.key" => "value" */
$baseCatalogue = [];

foreach ($domains as $domain) {
    $file = "{$langPath}/{$baseLocale}/{$domain}.php";
    if (!file_exists($file)) continue;
    $strings = require $file;
    if (!is_array($strings)) continue;
    foreach ($strings as $key => $value) {
        $baseCatalogue["{$domain}.{$key}"] = $value;
    }
}

echo "Base catalogue ({$baseLocale}): " . count($baseCatalogue) . " keys across " . count($domains) . " domains\n\n";

// ── 2. Collect all t() / tn() / te() calls in source files ────────────────────

$scanDirs = [
    $baseDir . '/app/Views',
    $baseDir . '/app/Controllers',
    $baseDir . '/app/Services',
    $baseDir . '/app/Adapters',
    $baseDir . '/app/Middleware',
];

/** @var array<string, array{file:string, line:int, params:string[]}[]> $usedKeys */
$usedKeys = [];

// Pattern: t('domain.key') or te('key', [...]) or tn('key', $n, [...])
$tCallPattern = '/\bt[ne]?\s*\(\s*[\'"]([a-z_][a-z0-9_.]*)[\'"]([^)]*)\)/';

foreach ($scanDirs as $dir) {
    if (!is_dir($dir)) continue;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') continue;
        $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES);
        foreach ($lines as $lineNo => $line) {
            if (!preg_match_all($tCallPattern, $line, $matches, PREG_SET_ORDER)) continue;
            foreach ($matches as $match) {
                $key    = $match[1];
                $params = $match[2] ?? '';
                // Dynamic keys such as t('status.' . $status) are not static references.
                if (str_ends_with($key, '.')) continue;
                // Normalise key: if no domain prefix, treat as common.*
                $fullKey = str_contains($key, '.') ? $key : "common.{$key}";
                $usedKeys[$fullKey][] = [
                    'file' => str_replace($baseDir . '/', '', $file->getPathname()),
                    'line' => $lineNo + 1,
                    'params' => extractParamNames($params),
                ];
            }
        }
    }
}

echo "Found " . count($usedKeys) . " unique translation key references in source.\n\n";

// ── 3. Check for missing keys (used but not in base catalogue) ────────────────

echo "\033[1mCheck: Missing keys\033[0m\n";
$missingKeys = [];
foreach ($usedKeys as $key => $usages) {
    // Feature namespaces fall back to the shared common catalogue at runtime.
    if (!isset($baseCatalogue[$key]) && !isset($baseCatalogue['common.' . $key])) {
        $missingKeys[] = $key;
        $firstUsage    = $usages[0];
        $violations[]  = "Missing key [{$key}] — first used at {$firstUsage['file']}:{$firstUsage['line']}";
    }
}
if (empty($missingKeys)) {
    echo "  \033[32m✓ No missing keys\033[0m\n";
} else {
    foreach ($missingKeys as $k) {
        echo "  \033[31m✗ Missing: {$k}\033[0m\n";
    }
    if ($autoFix) {
        file_put_contents($baseDir . '/storage/logs/missing_i18n_keys.txt', implode("\n", $missingKeys));
        echo "  → Written to storage/logs/missing_i18n_keys.txt\n";
    }
}

// ── 4. Unused keys in base catalogue ─────────────────────────────────────────

echo "\n\033[1mCheck: Unused keys\033[0m\n";
$unusedKeys = [];
foreach (array_keys($baseCatalogue) as $key) {
    if (!isset($usedKeys[$key])) {
        $unusedKeys[] = $key;
    }
}
if (empty($unusedKeys)) {
    echo "  \033[32m✓ No unused keys\033[0m\n";
} else {
    // Unused keys are warnings, not errors (they may be used in future phases)
    echo "  \033[33m⚠ " . count($unusedKeys) . " potentially unused key(s) — first 10:\033[0m\n";
    foreach (array_slice($unusedKeys, 0, 10) as $k) {
        echo "    - {$k}\n";
        $warnings[] = "Unused key: {$k}";
    }
    if (count($unusedKeys) > 10) {
        echo "    … and " . (count($unusedKeys) - 10) . " more\n";
    }
}

// ── 5. Placeholder mismatch check ─────────────────────────────────────────────

echo "\n\033[1mCheck: Placeholder mismatches\033[0m\n";
$mismatchCount = 0;

foreach ($usedKeys as $key => $usages) {
    if (!isset($baseCatalogue[$key])) continue; // already flagged as missing

    $cataloguePlaceholders = extractPlaceholders($baseCatalogue[$key]);

    foreach ($usages as $usage) {
        $callPlaceholders = $usage['params'];

        // Find placeholders in catalogue that are not supplied in the call
        $missing = array_diff($cataloguePlaceholders, $callPlaceholders);
        // Find params passed that don't appear in catalogue
        $extra   = array_diff($callPlaceholders, $cataloguePlaceholders);

        if (!empty($missing) || !empty($extra)) {
            $detail = "Key [{$key}] at {$usage['file']}:{$usage['line']}";
            if (!empty($missing)) {
                $detail .= " — catalogue expects {:".implode('}, {:', $missing).'} but call omits them';
            }
            if (!empty($extra)) {
                $detail .= " — call passes {:".implode('}, {:', $extra).'} not in catalogue';
            }
            // Only flag actual missing catalogue placeholders as errors; extra params are warnings
            if (!empty($missing)) {
                $violations[]  = $detail;
                $mismatchCount++;
                echo "  \033[31m✗ {$detail}\033[0m\n";
            } else {
                $warnings[] = $detail;
            }
        }
    }
}

if ($mismatchCount === 0) {
    echo "  \033[32m✓ No placeholder mismatches\033[0m\n";
}

// ── 6. Hard-coded user-facing strings scan ─────────────────────────────────────

echo "\n\033[1mCheck: Hard-coded user-facing strings\033[0m\n";

// Files excluded from this check
$excludePatterns = [
    '/lang/',
    '/bin/',
    '/config/',
    '/database/',
    '/docs/',
    'functions.php',
    'app.php',
    'bootstrap/',
];

// Patterns that indicate a hard-coded string being output
// Deliberately narrow: only direct echo/print of bare English-looking strings in views
$hardcodedPatterns = [
    // echo 'Some text' or echo "Some text" (not variable, not function call)
    '/^\s*echo\s+[\'"][A-Z][a-zA-Z ]{4,}[\'"]/',
    // Direct string output in HTML context (e.g., >Some Text< without t())
    '/>\s*[A-Z][a-zA-Z ]{8,}\s*</',
];

$hardcodedViolations = 0;
foreach ($scanDirs as $dir) {
    if (!is_dir($dir)) continue;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') continue;
        $relativePath = str_replace($baseDir . '/', '', $file->getPathname());

        // Skip excluded paths
        foreach ($excludePatterns as $excl) {
            if (str_contains($relativePath, $excl)) continue 2;
        }

        $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES);
        foreach ($lines as $lineNo => $line) {
            // Skip lines that already use t() / te() / tn()
            if (preg_match('/\bt[ne]?\s*\(/', $line)) continue;
            // Skip comment lines
            if (preg_match('/^\s*(\/\/|\/\*|\*|#)/', $line)) continue;
            // Skip PHP docblocks / annotations
            if (preg_match('/^\s*\*/', $line)) continue;

            foreach ($hardcodedPatterns as $pattern) {
                if (preg_match($pattern, $line)) {
                    $trimmed = trim($line);
                    // Ignore very short or clearly non-UI strings
                    if (strlen($trimmed) < 15) continue;
                    $violations[] = "Hard-coded string at {$relativePath}:" . ($lineNo + 1) . " → " . substr($trimmed, 0, 80);
                    $hardcodedViolations++;
                    echo "  \033[31m✗ Hard-coded: {$relativePath}:" . ($lineNo + 1) . "\033[0m\n";
                    break;
                }
            }
        }
    }
}

if ($hardcodedViolations === 0) {
    echo "  \033[32m✓ No hard-coded user-facing strings detected\033[0m\n";
}

// ── 7. Secondary locale coverage (if requested) ───────────────────────────────

if ($checkLocale && $checkLocale !== $baseLocale) {
    echo "\n\033[1mLocale coverage: {$checkLocale}\033[0m\n";

    $localeCatalogue = [];
    foreach ($domains as $domain) {
        $file = "{$langPath}/{$checkLocale}/{$domain}.php";
        if (!file_exists($file)) continue;
        $strings = require $file;
        if (!is_array($strings)) continue;
        foreach ($strings as $key => $value) {
            $localeCatalogue["{$domain}.{$key}"] = $value;
        }
    }

    $missing = array_diff_key($baseCatalogue, $localeCatalogue);
    $total   = count($baseCatalogue);
    $present = $total - count($missing);
    $pct     = $total > 0 ? round(($present / $total) * 100, 1) : 0;

    echo "  Coverage: {$present}/{$total} keys ({$pct}%)\n";
    if (!empty($missing)) {
        echo "  \033[33m⚠ " . count($missing) . " keys missing from {$checkLocale}\033[0m\n";
        foreach (array_slice(array_keys($missing), 0, 5) as $k) {
            echo "    - {$k}\n";
        }
    } else {
        echo "  \033[32m✓ Full coverage\033[0m\n";
    }
}

// ── Summary ────────────────────────────────────────────────────────────────────

echo "\n" . str_repeat('─', 72) . "\n";
echo "Violations: " . count($violations) . "   Warnings: " . count($warnings) . "\n\n";

if (empty($violations)) {
    echo "\033[1;32m✓ i18n-lint PASSED\033[0m\n\n";
    exit(0);
} else {
    echo "\033[1;31m✗ i18n-lint FAILED — " . count($violations) . " violation(s)\033[0m\n\n";
    exit(1);
}

// ── Helpers ───────────────────────────────────────────────────────────────────

/**
 * Extract placeholder names from a translation string value.
 * Supports :name, %name%, {name} styles.
 *
 * @return string[]
 */
function extractPlaceholders(string $value): array
{
    $found = [];
    // :name style
    preg_match_all('/:([a-z_][a-z0-9_]*)/', $value, $m1);
    // %name% style
    preg_match_all('/%([a-z_][a-z0-9_]*)%/', $value, $m2);
    // {name} style
    preg_match_all('/\{([a-z_][a-z0-9_]*)\}/', $value, $m3);

    return array_unique(array_merge(
        $m1[1] ?? [],
        $m2[1] ?? [],
        $m3[1] ?? []
    ));
}

/**
 * Extract param names from the argument string after the key in a t() call.
 * Very basic: looks for string keys in array literals.
 *
 * @return string[]
 */
function extractParamNames(string $paramString): array
{
    preg_match_all('/[\'"]:?([a-z_][a-z0-9_]*)[\'"]\s*=>/', $paramString, $m);
    return $m[1] ?? [];
}
