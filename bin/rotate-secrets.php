#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Key rotation CLI
 *
 * Usage (in a maintenance window):
 *   1. Update SECRETS_KEY in .env to the NEW key.
 *   2. Run: php bin/rotate-secrets.php --old-key=<OLD_SECRETS_KEY_HEX>
 *
 * The script re-encrypts every secret in tenant_secrets using the new key.
 * It reads the new key from .env (SECRETS_KEY) and the old key from --old-key.
 */

require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Database;
use App\Services\SecretsService;

$args   = array_slice($argv, 1);
$oldKey = null;

foreach ($args as $arg) {
    if (str_starts_with($arg, '--old-key=')) {
        $oldKey = substr($arg, 10);
    }
}

if (!$oldKey) {
    echo "\033[31mUsage: php bin/rotate-secrets.php --old-key=<OLD_HEX_KEY>\033[0m\n";
    echo "The new key must already be set as SECRETS_KEY in .env.\n";
    exit(1);
}

$newKey = env('SECRETS_KEY');
if (!$newKey) {
    echo "\033[31mERROR: SECRETS_KEY not set in .env.\033[0m\n";
    exit(1);
}

if ($oldKey === $newKey) {
    echo "\033[33mOld and new keys are identical — nothing to rotate.\033[0m\n";
    exit(0);
}

$db      = Database::getInstance();
$service = new SecretsService($db, $newKey);

echo "Rotating secrets encryption key...\n";

try {
    $count = $service->rotateAll($oldKey);
    echo "\033[32mSuccessfully rotated secrets for {$count} tenant(s).\033[0m\n";
    echo "Old key can now be discarded securely.\n";
} catch (\Throwable $e) {
    echo "\033[31mRotation FAILED: " . $e->getMessage() . "\033[0m\n";
    echo "The old key is still valid. Do NOT discard it.\n";
    exit(1);
}
