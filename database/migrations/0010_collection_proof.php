<?php

declare(strict_types=1);

return new class {
    public function up(PDO $pdo): void
    {
        $columns = $pdo->query("SHOW COLUMNS FROM `collection_tasks`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('proof_photo_path', $columns, true)) {
            $pdo->exec("ALTER TABLE `collection_tasks` ADD COLUMN `proof_photo_path` VARCHAR(500) NULL AFTER `problem_photo_path`");
        }
        if (!in_array('proof_confirmed_by', $columns, true)) {
            $pdo->exec("ALTER TABLE `collection_tasks` ADD COLUMN `proof_confirmed_by` VARCHAR(150) NULL AFTER `proof_photo_path`");
        }
        if (!in_array('proof_confirmed_role', $columns, true)) {
            $pdo->exec("ALTER TABLE `collection_tasks` ADD COLUMN `proof_confirmed_role` ENUM('customer','caretaker','site_manager','other','not_present') NOT NULL DEFAULT 'not_present' AFTER `proof_confirmed_by`");
        }
    }

    public function down(PDO $pdo): void
    {
        // Preserve collection evidence if this migration is rolled back.
    }
};
