<?php

declare(strict_types=1);

$storagePath = rtrim(env('STORAGE_PATH', dirname(__DIR__) . '/storage'), '/\\');

return [
    'base_path' => $storagePath,

    'disks' => [
        // General tenant attachments (served via download controller, not public)
        'private' => [
            'root'       => $storagePath . '/app/private',
            'visibility' => 'private',
        ],
        // Resized/compressed images that are safe to serve publicly
        'public' => [
            'root'       => $storagePath . '/app/public',
            'url'        => env('APP_URL', '') . '/storage',
            'visibility' => 'public',
        ],
        // National ID scans — extra-restricted, logged access
        'national_ids' => [
            'root'       => $storagePath . '/uploads/national_ids',
            'visibility' => 'private',
        ],
        'photos' => [
            'root'       => $storagePath . '/uploads/photos',
            'visibility' => 'private',
        ],
        'exports' => [
            'root'       => $storagePath . '/exports',
            'visibility' => 'private',
        ],
        'backups' => [
            'root'       => $storagePath . '/backups',
            'visibility' => 'private',
        ],
    ],

    // Allowed MIME types for uploads (extension => mime)
    'allowed_types' => [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'pdf'  => 'application/pdf',
        'csv'  => 'text/csv',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ],

    // Max upload size in bytes (default 10 MB)
    'max_size' => (int) env('UPLOAD_MAX_SIZE_MB', 10) * 1024 * 1024,

    // Client-side image compression target (communicated to JS)
    'image_max_dimension' => 1280,
    'image_quality'       => 0.7,
];
