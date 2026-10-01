<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;

abstract class BaseSeeder
{
    protected Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    abstract public function run(): void;

    /**
     * Insert a row only if a matching row does not already exist.
     * Prevents duplicate runs.
     */
    protected function upsert(string $table, array $data, array $uniqueKeys): void
    {
        $where   = array_intersect_key($data, array_flip($uniqueKeys));
        $clauses = implode(' AND ', array_map(fn($k) => "`{$k}` = ?", array_keys($where)));
        $exists  = $this->db->scalar("SELECT COUNT(*) FROM `{$table}` WHERE {$clauses}", array_values($where));

        if ((int) $exists > 0) {
            return;
        }

        $cols  = implode('`, `', array_keys($data));
        $phs   = implode(', ', array_fill(0, count($data), '?'));
        $this->db->insert("INSERT INTO `{$table}` (`{$cols}`) VALUES ({$phs})", array_values($data));
    }

    protected function info(string $msg): void
    {
        echo "    {$msg}\n";
    }
}
