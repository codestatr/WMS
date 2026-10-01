<?php

declare(strict_types=1);

return [
    // Password hashing
    'hash_algo'       => PASSWORD_BCRYPT,
    'hash_options'    => ['cost' => 12],

    // Password strength (validated server-side)
    'min_length'      => 10,
    'require_upper'   => true,
    'require_lower'   => true,
    'require_digit'   => true,
    'require_special' => true,

    // Re-authentication window for sensitive actions (seconds)
    'reauth_window'   => 300,

    // Email/SMS OTP settings
    'otp_digits'      => 6,
    'otp_ttl'         => 600,   // seconds
    'otp_max_attempts' => 5,

    // Password reset token TTL
    'reset_token_ttl' => 3600,  // seconds

    // Login throttle (references config/app.php throttle.login)
    'throttle_key'    => 'login',

    // Session idle timeout (seconds) — also in config/app.php
    'session_lifetime' => (int) env('SESSION_LIFETIME', 7200),

    // Remember-me duration (days)
    'remember_days'   => 30,

    // Guards
    'guards' => [
        'web'    => 'session',
        'api'    => 'token',
        'device' => 'hmac',
    ],

    // Roles that bypass standard tenant checks
    'super_roles' => ['platform_owner', 'super_admin'],
];
