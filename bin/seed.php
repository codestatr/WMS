#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Seeder Runner CLI
 *
 * Usage:
 *   php bin/seed.php                    # run all seeders in order
 *   php bin/seed.php RolesSeeder        # run one specific seeder
 *   php bin/seed.php --fresh            # truncate seeded tables first (dev only)
 */

require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Database;
use Database\Seeders\SeederRunner;

$db     = Database::getInstance();
$runner = new SeederRunner($db, dirname(__DIR__) . '/database/seeders');

$args   = array_slice($argv, 1);
$fresh  = in_array('--fresh', $args);
$target = null;

foreach ($args as $arg) {
    if (!str_starts_with($arg, '--')) {
        $target = $arg;
    }
}

if ($fresh) {
    if (env('APP_ENV') === 'production') {
        echo "\033[31mERROR: --fresh is not allowed in production.\033[0m\n";
        exit(1);
    }
    echo "Truncating seeded tables...\n";
    $runner->truncate();
}

if ($target) {
    $runner->runOne($target);
} else {
    $runner->runAll();
}
