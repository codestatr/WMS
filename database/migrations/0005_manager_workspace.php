<?php

declare(strict_types=1);

/** Ensure the tenant manager role has its workspace permissions on existing installs. */
return new class {
    public function up(PDO $pdo): void
    {
        $slugs=['aggregation.view','aggregation.manage','compliance.view','compliance.manage',
            'epr.view','epr.manage','epr.verify','custody.view','custody.manage','custody.dispose',
            'announcements.view','announcements.manage','rewards.view','rewards.manage','rewards.fulfil',
            'permits.view','permits.manage','levies.view','levies.manage'];
        $grant=$pdo->prepare("INSERT IGNORE INTO role_permissions (role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p ON p.slug=? WHERE r.tenant_id IS NULL AND r.slug='manager'");
        foreach($slugs as $slug)$grant->execute([$slug]);
    }

    public function down(PDO $pdo): void
    {
        // Preserve explicit grants that may have been added through role administration.
    }
};
