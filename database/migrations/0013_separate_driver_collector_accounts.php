<?php

declare(strict_types=1);

return new class {
    public function up(PDO $pdo): void
    {
        $pdo->exec("UPDATE roles SET name='Driver' WHERE tenant_id IS NULL AND slug='driver'");

        // Earlier Staff-created community collector accounts had a user record
        // but no collectors row, so they could not resolve in the collector app.
        $pdo->exec("INSERT INTO collectors
            (tenant_id,user_id,type,phone,status,registered_via,created_at,updated_at)
            SELECT u.tenant_id,u.id,'individual',u.phone,
                   CASE WHEN u.status='active' THEN 'active' ELSE 'pending' END,
                   'web',NOW(),NOW()
            FROM users u
            JOIN roles r ON r.id=u.role_id AND r.slug='community_collector'
            WHERE u.tenant_id IS NOT NULL AND u.phone IS NOT NULL AND u.deleted_at IS NULL
              AND NOT EXISTS (SELECT 1 FROM collectors c WHERE c.user_id=u.id AND c.tenant_id=u.tenant_id)
              AND NOT EXISTS (SELECT 1 FROM collectors c WHERE c.tenant_id=u.tenant_id AND c.phone=u.phone)");
    }

    public function down(PDO $pdo): void
    {
        // Preserve linked collector data; only restore the legacy role label.
        $pdo->exec("UPDATE roles SET name='Driver / Collector' WHERE tenant_id IS NULL AND slug='driver'");
    }
};
