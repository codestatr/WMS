<?php

declare(strict_types=1);

return new class {
    public function up(PDO $pdo): void
    {
        $pdo->exec("INSERT INTO permissions (`slug`,`group`,`label`) VALUES
            ('collection_tasks.view','collection','View the staff-wide collection task queue'),
            ('collection_tasks.manage','collection','Assign and process collection tasks')
            ON DUPLICATE KEY UPDATE `group`=VALUES(`group`),`label`=VALUES(`label`)");

        $pdo->exec("INSERT IGNORE INTO role_permissions (role_id,permission_id)
            SELECT r.id,p.id
            FROM roles r
            JOIN permissions p ON p.slug IN ('collection_tasks.view','collection_tasks.manage')
            WHERE r.slug IN ('manager','dispatcher')");
    }

    public function down(PDO $pdo): void
    {
        // Keep these grants because task queue access is part of the intended
        // manager and dispatcher role definitions.
    }
};
