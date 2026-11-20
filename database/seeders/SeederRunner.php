<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;

/**
 * SeederRunner — discovers and runs seeder classes in order.
 */
class SeederRunner
{
    private Database $db;
    private string   $path;

    /** Ordered list of seeder class names to run */
    private const ORDER = [
        'LocalesSeeder',
        'CountriesSeeder',
        'AdminAreaLevelsSeeder',
        'KenyaCountiesSeeder',
        'KenyaWardsSeeder',
        'WasteCategoriesSeeder',
        'RolesSeeder',
        'PermissionsSeeder',
        'FeatureFlagsSeeder',
        'SuperAdminSeeder',
        'NotificationTemplatesSeeder',
    ];

    public function __construct(Database $db, string $path)
    {
        $this->db   = $db;
        $this->path = rtrim($path, '/\\');
    }

    public function runAll(): void
    {
        foreach (self::ORDER as $name) {
            $this->runOne($name);
        }
        $this->info('All seeders completed.');
    }

    public function runOne(string $name): void
    {
        $file = $this->path . '/' . $name . '.php';
        if (!file_exists($file)) {
            $this->error("Seeder not found: {$name}");
            return;
        }

        require_once $file;
        $class = 'Database\\Seeders\\' . $name;

        if (!class_exists($class)) {
            $this->error("Class {$class} not found in {$file}");
            return;
        }

        $this->info("Seeding: {$name}");
        $seeder = new $class($this->db);
        $seeder->run();
        $this->info("  Done: {$name}");
    }

    public function truncate(): void
    {
        $pdo = $this->db->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        $tables = [
            'role_permissions', 'permissions', 'roles',
            'feature_flags', 'locales', 'country_settings',
            'admin_area_levels', 'admin_areas',
            'waste_categories', 'users',
        ];

        foreach ($tables as $t) {
            $pdo->exec("TRUNCATE TABLE `{$t}`");
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->info('Tables truncated.');
    }

    private function info(string $msg): void
    {
        echo "\033[32m{$msg}\033[0m\n";
    }

    private function error(string $msg): void
    {
        echo "\033[31m{$msg}\033[0m\n";
    }
}
