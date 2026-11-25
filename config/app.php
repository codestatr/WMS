<?php

declare(strict_types=1);

return [
    'name'    => env('APP_NAME', 'WMS'),
    'brand_name' => env('APP_BRAND_NAME', ''),
    'env'     => env('APP_ENV', 'production'),
    'debug'   => env('APP_DEBUG', false),
    'url'     => env('APP_URL', 'http://localhost'),
    'key'     => env('APP_KEY', ''),

    // Default locale (resolved per tenant at runtime)
    'locale'         => 'en',
    'fallback_locale' => 'en',
    'timezone'       => 'UTC',

    // Supported locales — all locale codes installed in lang/
    'supported_locales' => [
        // Tier 1
        'en', 'sw',
        // Tier 2
        'fr', 'rw', 'lg', 'am',
        // Tier 3 (skeletons)
        'om', 'ti', 'so', 'rn', 'ar',
    ],

    // RTL locales
    'rtl_locales' => ['ar', 'so'],

    // Locale → font overrides (loaded only for these locales)
    'locale_fonts' => [
        'am' => 'NotoSansEthiopic',
        'ti' => 'NotoSansEthiopic',
    ],

    // Feature flags defaults (overridden per tenant in DB)
    'features' => [
        'iot_enabled'      => env('IOT_ENABLED', false),
        'webpush_enabled'  => env('WEBPUSH_ENABLED', false),
        'whatsapp_enabled' => false,
        'simple_mode'      => true,
        'low_data_mode'    => true,
        'rewards_enabled'  => true,
        'epr_enabled'      => true,
        'county_mode'      => false,
    ],

    // Footer credit
    'footer_credit_visible' => env('FOOTER_CREDIT_VISIBLE', true),
    'footer_credit_text'    => env('FOOTER_CREDIT_TEXT', ''),

    // Product name (configurable per tenant)
    'product_name' => env('APP_NAME', 'WMS'),

    // Installer
    'installer_locked' => env('INSTALLER_LOCKED', false),

    // Session
    'session' => [
        'name'      => env('SESSION_NAME', 'wms_session'),
        'lifetime'  => (int) env('SESSION_LIFETIME', 7200),
        'secure'    => env('SESSION_SECURE', true),
        'samesite'  => env('SESSION_SAMESITE', 'Lax'),
        'path'      => '/',
    ],

    // Rate limiting defaults (overridden in .env)
    'throttle' => [
        'login'  => ['max' => (int) env('THROTTLE_LOGIN_MAX', 5), 'window' => (int) env('THROTTLE_LOGIN_WINDOW', 300)],
        'api'    => ['max' => (int) env('THROTTLE_API_MAX', 120), 'window' => (int) env('THROTTLE_API_WINDOW', 60)],
        'public' => ['max' => 30, 'window' => 60],
        'ussd'   => ['max' => 60, 'window' => 60],
        'sms'    => ['max' => 20, 'window' => 60],
        'push_prompt' => ['max' => 3, 'window' => 3600], // per phone per hour
    ],

    // Versioned API
    'api_version' => 'v1',
    'api_prefix'  => '/api/v1',
];
