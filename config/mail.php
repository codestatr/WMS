<?php

declare(strict_types=1);

return [
    'driver'     => env('MAIL_DRIVER', 'log'),
    'host'       => env('MAIL_HOST', 'smtp.mailtrap.io'),
    'port'       => (int) env('MAIL_PORT', 587),
    'encryption' => env('MAIL_ENCRYPTION', 'tls'),
    'username'   => env('MAIL_USERNAME', ''),
    'password'   => env('MAIL_PASSWORD', ''),
    'from'       => [
        'address' => env('MAIL_FROM_ADDRESS', 'noreply@wms.local'),
        'name'    => env('MAIL_FROM_NAME', 'WMS'),
    ],

    // Log path when driver=log
    'log_path'   => dirname(__DIR__) . '/storage/logs/mail.log',

    // Max retries in notification queue
    'max_retries' => 3,
    'retry_delay' => 300, // seconds
];
