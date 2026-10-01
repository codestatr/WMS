<?php

declare(strict_types=1);

/**
 * Migration Runner CLI
 * Usage:
 *   php bin/migrate.php              # run all pending migrations
 *   php bin/migrate.php --rollback   # rollback last batch
 *   php bin/migrate.php --status     # show migration status
 *   php bin/migrate.php --fresh      # drop all tables and re-run (dev only)
 */

require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Database;
use App\Core\MigrationRunner;

$db = Database::getInstance();
$runner = new MigrationRunner($db, dirname(__DIR__) . '/database/migrations');

$args = array_slice($argv, 1);

if (in_array('--fresh', $args)) {
    if (env('APP_ENV') === 'production') {
        echo "\033[31mERROR: --fresh is not allowed in production.\033[0m\n";
        exit(1);
    }
    echo "Dropping all tables...\n";
    $runner->fresh();
    echo "Running all migrations...\n";
    $runner->run();
} elseif (in_array('--rollback', $args)) {
    $runner->rollback();
} elseif (in_array('--status', $args)) {
    $runner->status();
} else {
    $runner->run();
}
