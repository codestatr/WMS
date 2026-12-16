<?php

declare(strict_types=1);

/**
 * Global helper functions.
 * Loaded by Composer autoloader (autoload.files).
 */

use App\Core\{Application, Csrf, Money, Translator};

/** Return a small, decorative inline SVG from the shared interface icon set. */
function ui_icon(string $name, string $class = 'ui-icon'): string
{
    $paths = [
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'alert' => '<path d="M12 9v4m0 4h.01M10.3 3.9 2.7 17.2A2 2 0 0 0 4.4 20h15.2a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M8 10h8M8 14h8M8 18h5"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/>',
        'map' => '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15m6-12v15"/>',
        'wallet' => '<rect x="3" y="6" width="18" height="15" rx="2"/><path d="M3 9h18M16 14h2"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'phone' => '<path d="M5 4h4l2 5-3 2a15 15 0 0 0 5 5l2-3 5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'recycle' => '<path d="m7 7 2-3h6l2 3m-12 2-2 4 3 5h4m7-9 2 4-3 5h-4m-3-8h6m-3 0-2 4"/>',
        'pin' => '<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'message' => '<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8A8.5 8.5 0 0 1 8.7 3.9a8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/>',
        'money' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18m-9 2v5"/>',
        'lock' => '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/>',
        'play' => '<path d="m8 5 12 7-12 7z"/>',
        'forward' => '<path d="m5 5 10 7-10 7zM19 5v14"/>',
        'circle' => '<circle cx="12" cy="12" r="8"/>',
        'refresh' => '<path d="M20 7v5h-5M4 17v-5h5"/><path d="M5.6 9A7 7 0 0 1 18 6l2 6M4 12l2 6a7 7 0 0 0 12.4-3"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8m-8 4h8"/>',
        'wrench' => '<path d="M14.7 6.3a5 5 0 0 0-6.4 6.4L3 18l3 3 5.3-5.3a5 5 0 0 0 6.4-6.4L14 13l-3-3z"/>',
        'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        'ticket' => '<path d="M4 8a2 2 0 0 0 0 4 2 2 0 0 1 0 4v2h16v-2a2 2 0 0 1 0-4 2 2 0 0 0 0-4V6H4z"/><path d="M12 8v2m0 4v2"/>',
        'star' => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m14-9a4 4 0 0 1 3 4v2M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm8-7a4 4 0 0 1 0 8"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>',
        'printer' => '<path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6z"/>',
        'leaf' => '<path d="M20 4c-8 0-14 3-14 10a6 6 0 0 0 6 6c7 0 10-6 8-16Z"/><path d="M4 21c2-5 6-8 12-11"/>',
        'box' => '<path d="m12 3 9 5-9 5-9-5zM3 8v9l9 5 9-5V8M12 13v9"/>',
        'sofa' => '<path d="M5 12V8a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v4m-16 0a2 2 0 0 0-2 2v4h20v-4a2 2 0 0 0-2-2M5 18v3m14-3v3M7 12h10"/>',
        'laptop' => '<rect x="4" y="4" width="16" height="12" rx="1"/><path d="M2 20h20l-2-4H4z"/>',
        'brick' => '<path d="M3 7h18v14H3zM3 12h18M9 7v5m6 0v5m-6 0v4"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.1 0l3-3A5 5 0 0 0 13 2.9l-1.7 1.7m2.7 6.4a5 5 0 0 0-7.1 0l-3 3A5 5 0 0 0 11 21.1l1.7-1.7"/>',
        'battery' => '<rect x="2" y="7" width="18" height="10" rx="2"/><path d="M22 10v4M6 10h2v4H6zm4 0h2v4h-2z"/>',
        'chart' => '<path d="M3 3v18h18M8 16v-5m5 5V6m5 10V9"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.6.9l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.6-.9l-1.7.6-1.4-2.4 1.4-1.1a8 8 0 0 1 0-1.9l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.6-.9l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.6.9l1.7-.6 1.4 2.4-1.4 1.1a8 8 0 0 1 0 1.9Z"/>',
          'signal' => '<path d="M5 18v-4m5 4V9m5 9V5m5 13v-7"/>',
          'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
          'building' => '<path d="M4 21V4l8-2v19m0-12h8v12M2 21h20M7 6v1m0 4v1m0 4v1m9-2v1m3-1v1"/>',
        'pause' => '<path d="M8 5v14m8-14v14"/>',
        'truck' => '<path d="M3 6h11v11H3zM14 10h4l3 3v4h-7z"/><circle cx="7" cy="19" r="2"/><circle cx="18" cy="19" r="2"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'moon' => '<path d="M20.5 15.5A8.5 8.5 0 0 1 8.5 3.5 8.5 8.5 0 1 0 20.5 15.5Z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4 1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
    ];
    $path = $paths[$name] ?? $paths['clipboard'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
}

/** Resolve a semantic color token for output formats that cannot consume CSS variables (meta tags and PDFs). */
function theme_color(string $token): string
{
    static $css = null;
    if ($css === null) {
        $css = @file_get_contents(base_path('public/css/app.css')) ?: '';
    }
    if (preg_match('/--' . preg_quote($token, '/') . '\\s*:\\s*(#[0-9a-fA-F]{3,8})\\b/', $css, $match)) {
        return $match[1];
    }
    return 'currentColor';
}

/** Return the tenant-wide appearance preference shared by all portals and users. */
function tenant_theme_mode(mixed $tenant = null): string
{
    static $modes = [];
    $tenantId = $tenant instanceof \App\Core\TenantScope
        ? $tenant->id()
        : (is_array($tenant) ? (int)($tenant['id'] ?? 0)
            : (is_object($tenant) && method_exists($tenant, 'get') ? (int)$tenant->get('id', 0) : 0));
    if ($tenantId < 1) return 'light';
    if (isset($modes[$tenantId])) return $modes[$tenantId];

    try {
        $value = \App\Core\Database::getInstance()->scalar(
            "SELECT `value` FROM tenant_settings WHERE tenant_id=? AND `key`='theme_mode' LIMIT 1",
            [$tenantId]
        );
        $modes[$tenantId] = in_array($value, ['light', 'dark'], true) ? $value : 'light';
    } catch (\Throwable) {
        $modes[$tenantId] = 'light';
    }
    return $modes[$tenantId];
}

/** Pick a readable theme foreground for a PDF or metadata color value. */
function theme_contrast_text(string $hex): string
{
    if (!preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex)) {
        return theme_color('text');
    }
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
    $luminance = (0.2126 * hexdec(substr($hex, 0, 2)) + 0.7152 * hexdec(substr($hex, 2, 2)) + 0.0722 * hexdec(substr($hex, 4, 2))) / 255;
    return theme_color($luminance > 0.58 ? 'text' : 'sidebar-text');
}

/** Build safe tenant brand overrides for layouts that use the shared theme tokens. */
function tenant_brand_css(mixed $tenant = null): string
{
    $color = null;
    if ($tenant instanceof \App\Core\TenantScope) {
        $color = $tenant->primaryColor();
    } elseif (is_object($tenant) && method_exists($tenant, 'get')) {
        $color = $tenant->get('primary_color');
    } elseif (is_array($tenant)) {
        $color = $tenant['primary_color'] ?? null;
    }
    if (!$color || !preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color)) {
        return '';
    }

    $hex = ltrim($color, '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    $red = hexdec(substr($hex, 0, 2));
    $green = hexdec(substr($hex, 2, 2));
    $blue = hexdec(substr($hex, 4, 2));
    $brandChannels = "{$red} {$green} {$blue}";
    $hover = sprintf('#%02X%02X%02X', (int) round($red * .82), (int) round($green * .82), (int) round($blue * .82));
    $luminance = (0.2126 * $red + 0.7152 * $green + 0.0722 * $blue) / 255;
    $foreground = $luminance > 0.58 ? '#0F172A' : '#FFFFFF';

    // The dark-mode stylesheet uses more specific selectors than :root. Repeat
    // the tenant tokens at matching specificity so the selected tenant brand
    // remains visible in both light and dark mode, including the PWA header.
    return '<style>:root,:root[data-theme="dark"],:root:not([data-theme="light"]){--brand-800:' . $brandChannels . ';--primary:' . $color
        . ';--on-primary:' . $foreground . ';--primary-hover:' . $hover . ';--sidebar-bg:' . $color
        . ';--sidebar-bg-dark:' . $hover . ';--sidebar-active-bg:' . $hover
        . ';--sidebar-text:' . $foreground
        . ';--chart-accent:' . $color . ';--link:' . $color
        . ';--focus-ring:' . $color . ';}</style>';
}

/** Return the configured tenant brand with the WMS product suffix. */
function wms_brand_name(mixed $tenant = null): string
{
    $tenantValue = static function (string $key) use ($tenant): mixed {
        if ($tenant instanceof \App\Core\TenantScope) return $tenant->get($key);
        if (is_array($tenant)) return $tenant[$key] ?? null;
        if (is_object($tenant) && method_exists($tenant, 'get')) return $tenant->get($key);
        return null;
    };
    $candidates = [
        $tenantValue('product_name'),
        $tenantValue('name'),
        config('app.brand_name', ''),
        config('app.name', ''),
    ];
    foreach ($candidates as $candidate) {
        $brand = trim((string)$candidate);
        if ($brand === '' || strcasecmp($brand, 'East Africa WMS') === 0) continue;
        $brand = preg_replace('/\s+WMS$/i', '', $brand) ?? $brand;
        if ($brand !== '') return $brand . ' WMS';
    }
    return 'WMS';
}

/** Prefix a download filename with a filesystem-safe tenant brand. */
function wms_branded_filename(string $filename, ?\App\Core\TenantScope $tenant = null): string
{
    $brand = preg_replace('/[^A-Za-z0-9]+/', '-', wms_brand_name($tenant));
    $brand = trim((string)$brand, '-') ?: 'wms';
    return $brand . '-' . basename($filename);
}

/** Add a visible brand and report line to an exported CSV. Importers skip this comment row. */
function wms_brand_contact_details(\App\Core\TenantScope|array|null $tenant = null): array
{
    $tenantId = $tenant instanceof \App\Core\TenantScope ? $tenant->id() : (int)($tenant['id'] ?? 0);
    if ($tenantId <= 0) return [];
    $rows = \App\Core\Database::getInstance()->select(
        "SELECT `key`, `value` FROM tenant_settings WHERE tenant_id=? AND `key` IN ('contact_phone','contact_email','contact_website','contact_address','brand_tagline','registration_number','tax_id','postal_address','company_city','support_url','facebook_url','linkedin_url','instagram_url','document_accent_color','document_accent_mode','footer_note','logo_position','logo_size')",
        [$tenantId]
    );
    $details = [];
    foreach ($rows as $row) {
        $key = (string)($row['key'] ?? '');
        $value = trim((string)($row['value'] ?? ''));
        if ($value !== '' && in_array($key, ['contact_phone','contact_email','contact_website','contact_address','brand_tagline','registration_number','tax_id','postal_address','company_city','support_url','facebook_url','linkedin_url','instagram_url','document_accent_color','document_accent_mode','footer_note','logo_position','logo_size'], true)) {
            $details[$key] = preg_replace('/[\r\n]+/', ' ', $value) ?? $value;
        }
    }
    return $details;
}

function wms_branded_csv(string $csv, string $title, ?\App\Core\TenantScope $tenant = null): string
{
    $label = trim(preg_replace('/[\r\n]+/', ' ', $title) ?? $title);
    $contact = wms_brand_contact_details($tenant);
    $contactLabels = ['contact_phone' => 'Phone', 'contact_email' => 'Email', 'contact_website' => 'Website', 'contact_address' => 'Address', 'brand_tagline' => 'Tagline', 'registration_number' => 'Registration no.', 'tax_id' => 'Tax ID', 'postal_address' => 'Postal address', 'company_city' => 'City', 'support_url' => 'Support', 'facebook_url' => 'Facebook', 'linkedin_url' => 'LinkedIn', 'instagram_url' => 'Instagram', 'footer_note' => 'Footer note'];
    $contactLine = [];
    foreach ($contactLabels as $key => $contactLabel) {
        if (!empty($contact[$key])) $contactLine[] = $contactLabel . ': ' . $contact[$key];
    }
    $line = '# ' . wms_brand_name($tenant) . ' — ' . $label . ' — Generated ' . date('Y-m-d H:i:s')
        . ($contactLine ? ' — ' . implode(' | ', $contactLine) : '');
    $stream = fopen('php://temp', 'r+');
    fputcsv($stream, [$line], ',', '"', '', "\r\n");
    rewind($stream);
    $branding = stream_get_contents($stream);
    fclose($stream);
    return $branding . $csv;
}

function tenant_logo_url(mixed $tenant = null): ?string
{
    if ($tenant instanceof \App\Core\TenantScope) {
        $logoPath = $tenant->logoPath();
        $updatedAt = $tenant->get('updated_at');
    } elseif (is_object($tenant) && method_exists($tenant, 'get')) {
        $logoPath = $tenant->get('logo_path');
        $updatedAt = $tenant->get('updated_at');
    } elseif (is_array($tenant)) {
        $logoPath = $tenant['logo_path'] ?? null;
        $updatedAt = $tenant['updated_at'] ?? null;
    } else {
        $logoPath = null;
        $updatedAt = null;
    }
    if (!$logoPath) {
        return null;
    }
    $version = rawurlencode((string) ($updatedAt ?? ''));
    return asset('tenant-brand-logo') . ($version !== '' ? '?v=' . $version : '');
}

// ── Application ───────────────────────────────────────────────────────────────

function app(string $abstract = ''): mixed
{
    $instance = Application::getInstance();
    return $abstract ? $instance->make($abstract) : $instance;
}

function config(string $key, mixed $default = null): mixed
{
    return Application::getInstance()->config($key, $default);
}

function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? getenv($key);
    if ($value === false) {
        return $default;
    }
    return match (strtolower((string) $value)) {
        'true', '(true)'   => true,
        'false', '(false)' => false,
        'null', '(null)'   => null,
        default            => $value,
    };
}

function storage_path(string $relative = ''): string
{
    return Application::getInstance()->storagePath($relative);
}

function base_path(string $relative = ''): string
{
    return Application::getInstance()->path($relative);
}

// ── Translation ───────────────────────────────────────────────────────────────

/**
 * Translate a key.
 */
function t(string $key, array $params = [], ?string $locale = null): string
{
    return Translator::getInstance()->t($key, $params, $locale);
}

/**
 * Plural-aware translation.
 */
function tn(string $key, int|float $n, array $params = [], ?string $locale = null): string
{
    return Translator::getInstance()->tn($key, $n, $params, $locale);
}

/**
 * HTML-escaped translation (use in views where output is rendered as HTML).
 */
function te(string $key, array $params = [], ?string $locale = null): string
{
    return htmlspecialchars(t($key, $params, $locale), ENT_QUOTES, 'UTF-8');
}

/** Password length used by account forms, including a tenant override. */
function password_min_length(mixed $tenant = null): int
{
    $min = (int) config('auth.min_length', 10);
    $tenantId = $tenant instanceof \App\Core\TenantScope
        ? $tenant->id()
        : (is_array($tenant) ? (int) ($tenant['id'] ?? 0) : (is_numeric($tenant) ? (int) $tenant : 0));
    if ($tenantId > 0) {
        $value = \App\Core\Database::getInstance()->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id=? AND `key`='min_password_length' LIMIT 1",
            [$tenantId]
        );
        if ($value !== null && ctype_digit((string) $value)) {
            $min = min(128, max(8, (int) $value));
        }
    }
    return $min;
}

/** Resolve configurable footer credit text, falling back to the active locale. */
function footer_credit_text(?string $locale = null): string
{
    $custom = trim((string)config('app.footer_credit_text', ''));
    return $custom !== '' ? $custom : t('footer.credit', [], $locale);
}

// ── CSRF ──────────────────────────────────────────────────────────────────────

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return Csrf::field();
}

// ── Money ─────────────────────────────────────────────────────────────────────

function money(int $minor, string $currency): Money
{
    return Money::ofMinor($minor, $currency);
}

function format_money(int $minor, string $currency): string
{
    return Money::ofMinor($minor, $currency)->format();
}

/** Return a customer-friendly payment name while keeping provider slugs internal. */
function wms_payment_method_label(mixed $value): string
{
    $label = trim((string) ($value ?? ''));
    if ($label === '') {
        return 'Payment';
    }

    $key = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '_', $label), '_'));
    if (in_array($key, ['mpesa', 'm_pesa', 'mpesa_daraja', 'm_pesa_daraja', 'mpesadaraja'], true)) {
        return 'M-Pesa';
    }

    return ucwords(str_replace('_', ' ', $label));
}

function boolish(mixed $value, bool $default = false): bool
{
    if (is_bool($value)) {
        return $value;
    }

    if (is_int($value)) {
        return $value === 1;
    }

    if (is_string($value)) {
        $normalized = strtolower(trim($value));
        if (in_array($normalized, ['1', 'true', 'yes', 'on', 'enabled'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'no', 'off', 'disabled', ''], true)) {
            return false;
        }
    }

    return (bool) ($value ?? $default);
}

// ── HTML / Output ─────────────────────────────────────────────────────────────

/**
 * HTML-escape a value for safe output in HTML context.
 * Always use this; never echo raw user input.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Output a value and die (debug helper; must not exist in production).
 * Kept as void for compatibility with older PHP analysis tooling while the function exits.
 */
function dd(mixed ...$args): void
{
    if (env('APP_ENV') === 'production') {
        throw new \RuntimeException('dd() called in production. Remove all dd() calls before deployment.');
    }
    foreach ($args as $arg) {
        echo '<pre style="font:12px monospace;background:#1e1e1e;color:#d4d4d4;padding:16px;margin:8px">';
        echo e(print_r($arg, true));
        echo '</pre>';
    }
    exit(1);
}

// ── URL helpers ───────────────────────────────────────────────────────────────

function route(string $name, array $params = []): string
{
    // Route URL generation — requires Router to be in the container
    // In views this is satisfied by the global $router available in templates
    global $router;
    if ($router instanceof \App\Core\Router) {
        return $router->url($name, $params);
    }
    return '#';
}

function asset(string $path): string
{
    $base = request_base_url();
    $relativePath = ltrim($path, '/');
    $url = $base . '/' . $relativePath;
    $file = base_path('public/' . $relativePath);
    if (is_file($file)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . 'v=' . (string) filemtime($file);
    }
    return $url;
}

function request_base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? null;
    $script = $_SERVER['SCRIPT_NAME'] ?? '';

    if ($host && $script !== '') {
        $basePath = str_replace('\\', '/', dirname($script));
        $basePath = $basePath === '/' || $basePath === '.' ? '' : '/' . trim($basePath, '/');
        return $scheme . '://' . $host . $basePath;
    }

    return rtrim(config('app.url', ''), '/');
}

// ── Date / time ───────────────────────────────────────────────────────────────

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

// ── Security ──────────────────────────────────────────────────────────────────

/**
 * Constant-time string comparison (prevents timing attacks).
 */
function secure_equals(string $a, string $b): bool
{
    return hash_equals($a, $b);
}

/**
 * Generate a cryptographically secure random hex string.
 */
function random_hex(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

/**
 * Generate a UUID v4.
 */
function uuid(): string
{
    return \App\Core\BaseModel::generateUuid();
}
