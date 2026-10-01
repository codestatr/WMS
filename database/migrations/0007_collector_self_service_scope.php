<?php

declare(strict_types=1);

/** Keep community collectors in their own field portal, away from the staff directory. */
return new class {
    public function up(PDO $pdo): void
    {
        $pdo->exec("DELETE rp FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.tenant_id IS NULL AND r.slug='community_collector' AND p.slug='collectors.view'");
    }

    public function down(PDO $pdo): void
    {
        $grant=$pdo->prepare("INSERT IGNORE INTO role_permissions (role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p ON p.slug='collectors.view' WHERE r.tenant_id IS NULL AND r.slug='community_collector'");
        $grant->execute();
    }
};
