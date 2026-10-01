<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * MigrationRunner
 *
 * Discovers migration files in database/migrations/, runs pending ones in
 * filename order, records each in the `migrations` table, and supports
 * batch rollback.
 */
class MigrationRunner
{
    private Database $db;
    private string   $path;

    public function __construct(Database $db, string $migrationsPath)
    {
        $this->db   = $db;
        $this->path = rtrim($migrationsPath, '/\\');
        $this->ensureMigrationsTable();
    }

    // ── Public interface ────────────────────────────────────────────────────

    public function run(): void
    {
        $pending = $this->pending();

        if (empty($pending)) {
            $this->info('Nothing to migrate.');
            return;
        }

        $batch = $this->nextBatch();

        foreach ($pending as $file) {
            $this->runFile($file, $batch);
        }

        $this->info(sprintf('Migrated %d file(s) in batch %d.', count($pending), $batch));
    }

    public function rollback(): void
    {
        $batch = $this->lastBatch();

        if ($batch === 0) {
            $this->info('Nothing to rollback.');
            return;
        }

        $migrations = $this->migrationsInBatch($batch);

        foreach (array_reverse($migrations) as $name) {
            $this->rollbackFile($name);
        }

        $this->info(sprintf('Rolled back batch %d (%d migration(s)).', $batch, count($migrations)));
    }

    public function status(): void
    {
        $ran     = $this->ranMigrations();
        $files   = $this->discoverFiles();
        $ranSet  = array_flip(array_column($ran, 'migration'));

        echo "\n\033[1mMigration Status\033[0m\n";
        echo str_repeat('-', 70) . "\n";

        foreach ($files as $file) {
            $name   = basename($file, '.php');
            $status = isset($ranSet[$name]) ? "\033[32mRan\033[0m" : "\033[33mPending\033[0m";
            $batch  = isset($ranSet[$name]) ? "  batch=" . $ran[array_search($name, array_column($ran, 'migration'))]['batch'] : '';
            printf("  %-50s %s%s\n", $name, $status, $batch);
        }

        echo str_repeat('-', 70) . "\n\n";
    }

    public function fresh(): void
    {
        $pdo = $this->db->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->ensureMigrationsTable();
    }

    // ── Private helpers ─────────────────────────────────────────────────────

    private function ensureMigrationsTable(): void
    {
        $this->db->getPdo()->exec("
            CREATE TABLE IF NOT EXISTS `migrations` (
              `id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `migration` VARCHAR(255) NOT NULL,
              `batch`     INT          NOT NULL,
              `run_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_migration` (`migration`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function discoverFiles(): array
    {
        $files = glob($this->path . '/*.php');
        sort($files);
        return $files;
    }

    /** @return string[] migration names that have already run */
    private function ranMigrations(): array
    {
        return $this->db->getPdo()
            ->query("SELECT migration, batch FROM migrations ORDER BY id ASC")
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    private function pending(): array
    {
        $ran   = array_column($this->ranMigrations(), 'migration');
        $files = $this->discoverFiles();
        return array_filter($files, fn($f) => !in_array(basename($f, '.php'), $ran));
    }

    private function nextBatch(): int
    {
        return $this->lastBatch() + 1;
    }

    private function lastBatch(): int
    {
        $row = $this->db->getPdo()
            ->query("SELECT MAX(batch) AS b FROM migrations")
            ->fetch(PDO::FETCH_ASSOC);
        return (int) ($row['b'] ?? 0);
    }

    private function migrationsInBatch(int $batch): array
    {
        $stmt = $this->db->getPdo()->prepare(
            "SELECT migration FROM migrations WHERE batch = ? ORDER BY id ASC"
        );
        $stmt->execute([$batch]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private function runFile(string $file, int $batch): void
    {
        $name = basename($file, '.php');
        $this->info("Migrating: {$name}");

        $migration = require $file;

        if (!is_object($migration) || !method_exists($migration, 'up')) {
            throw new \RuntimeException("Migration {$name} must return an object with an up() method.");
        }

        $pdo = $this->db->getPdo();
        try {
            $migration->up($pdo);

            $stmt = $pdo->prepare("INSERT INTO migrations (migration, batch) VALUES (?, ?)");
            $stmt->execute([$name, $batch]);

            $this->info("  Migrated: {$name}");
        } catch (\Throwable $e) {
            // MySQL implicitly commits DDL, so a transaction may already have
            // ended while the migration was running.
            if ($pdo->inTransaction()) $pdo->rollBack();
            $this->error("  FAILED: {$name} — " . $e->getMessage());
            throw $e;
        }
    }

    private function rollbackFile(string $name): void
    {
        $file = $this->path . '/' . $name . '.php';

        if (!file_exists($file)) {
            $this->error("  File not found for rollback: {$name}");
            return;
        }

        $this->info("Rolling back: {$name}");
        $migration = require $file;

        if (!is_object($migration) || !method_exists($migration, 'down')) {
            $this->error("  No down() method on {$name}; skipping.");
            return;
        }

        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();

        try {
            $migration->down($pdo);

            $stmt = $pdo->prepare("DELETE FROM migrations WHERE migration = ?");
            $stmt->execute([$name]);

            $pdo->commit();
            $this->info("  Rolled back: {$name}");
        } catch (\Throwable $e) {
            $pdo->rollBack();
            $this->error("  FAILED rollback: {$name} — " . $e->getMessage());
            throw $e;
        }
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
