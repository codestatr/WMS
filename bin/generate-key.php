#!/usr/bin/env php
<?php
/**
 * Generate a 32-byte random APP_KEY hex string.
 * Usage: php bin/generate-key.php
 */
echo 'APP_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL;
