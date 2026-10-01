<?php

declare(strict_types=1);

$publicDir = __DIR__ . '/public';
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH) ?? '/';

// Let PHP serve real files/directories directly when they exist.
$absolutePath = $publicDir . $path;
if ($path !== '/' && is_file($absolutePath)) {
    return false;
}

if ($path !== '/' && is_dir($absolutePath)) {
    return false;
}

// Route all unmatched URLs to the front controller.
$_SERVER['SCRIPT_FILENAME'] = $publicDir . '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require $publicDir . '/index.php';
