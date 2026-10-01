<?php

declare(strict_types=1);

return new class {
    public function up(PDO $pdo): void
    {
        $columns = $pdo->query("SHOW COLUMNS FROM `announcements`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('is_pinned', $columns, true)) {
            $pdo->exec(
                "ALTER TABLE `announcements`
                 ADD COLUMN `is_pinned` TINYINT(1) NOT NULL DEFAULT 0 AFTER `expires_at`"
            );
        }

        $indexes = $pdo->query("SHOW INDEX FROM `announcements`")->fetchAll(PDO::FETCH_ASSOC);
        $hasPinnedIndex = array_filter($indexes, static fn(array $index): bool => $index['Key_name'] === 'idx_ann_pinned');
        if (!$hasPinnedIndex) {
            $pdo->exec("ALTER TABLE `announcements` ADD INDEX `idx_ann_pinned` (`is_pinned`)");
        }
    }

    public function down(PDO $pdo): void
    {
        // This repair migration is intentionally irreversible: is_pinned is part
        // of the canonical schema and may have predated the migration on some DBs.
    }
};
