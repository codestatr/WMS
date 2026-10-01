<?php

declare(strict_types=1);

/** Separate staff-wide task administration from field-worker task execution. */
return new class {
    public function up(PDO $pdo): void
    {
        $permissions=[
            ['collection_tasks.view','collection','View the staff-wide collection task queue'],
            ['collection_tasks.manage','collection','Assign and process collection tasks'],
        ];
        $insert=$pdo->prepare("INSERT INTO permissions (`slug`,`group`,`label`) VALUES (?,?,?) ON DUPLICATE KEY UPDATE `group`=VALUES(`group`),`label`=VALUES(`label`)");
        foreach($permissions as $permission)$insert->execute($permission);

        $grant=$pdo->prepare("INSERT IGNORE INTO role_permissions (role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p ON p.slug=? WHERE r.tenant_id IS NULL AND r.slug IN ('manager','dispatcher')");
        foreach(['collection_tasks.view','collection_tasks.manage'] as $slug)$grant->execute([$slug]);

        // The dispatcher workspace is operational; do not expose finance/revenue reports there.
        $pdo->exec("DELETE rp FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.tenant_id IS NULL AND r.slug='dispatcher' AND p.slug='reports.view'");
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec("DELETE rp FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.tenant_id IS NULL AND r.slug IN ('manager','dispatcher') AND p.slug IN ('collection_tasks.view','collection_tasks.manage')");
        $pdo->exec("DELETE FROM permissions WHERE slug IN ('collection_tasks.view','collection_tasks.manage')");
    }
};
