<?php

declare(strict_types=1);

return new class {
    public function up(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_inventory (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant_id INT UNSIGNED NOT NULL,
            item_name VARCHAR(150) NOT NULL, category VARCHAR(80) NOT NULL, asset_tag VARCHAR(80) NULL,
            quantity_total INT UNSIGNED NOT NULL DEFAULT 0, quantity_assigned INT UNSIGNED NOT NULL DEFAULT 0,
            reorder_level INT UNSIGNED NOT NULL DEFAULT 0,
            condition_status ENUM('good','fair','needs_repair','damaged') NOT NULL DEFAULT 'good',
            storage_location VARCHAR(150) NULL, notes TEXT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_equipment_asset_tag (tenant_id, asset_tag),
            KEY idx_equipment_tenant_active (tenant_id, is_active, category),
            CONSTRAINT fk_equipment_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS equipment_inventory_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tenant_id INT UNSIGNED NOT NULL,
            inventory_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL,
            action ENUM('received','issued','returned','adjusted') NOT NULL, quantity INT UNSIGNED NOT NULL,
            assigned_to VARCHAR(150) NULL, notes VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_equipment_events_item (tenant_id, inventory_id, created_at),
            CONSTRAINT fk_equipment_event_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
            CONSTRAINT fk_equipment_event_item FOREIGN KEY (inventory_id) REFERENCES equipment_inventory(id) ON DELETE CASCADE,
            CONSTRAINT fk_equipment_event_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("INSERT INTO permissions (slug, `group`, label) VALUES ('inventory.view','fleet','View equipment inventory'),('inventory.manage','fleet','Manage equipment stock and assignments') ON DUPLICATE KEY UPDATE label=VALUES(label)");
        $pdo->exec("INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p ON p.slug IN ('inventory.view','inventory.manage') WHERE r.tenant_id IS NULL AND r.slug IN ('manager','super_admin')");
        $pdo->exec("INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p ON p.slug='inventory.view' WHERE r.tenant_id IS NULL AND r.slug='dispatcher'");
    }
    public function down(PDO $pdo): void
    {
        $pdo->exec("DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.slug IN ('inventory.view','inventory.manage')");
        $pdo->exec("DELETE FROM permissions WHERE slug IN ('inventory.view','inventory.manage')");
        $pdo->exec("DROP TABLE IF EXISTS equipment_inventory_events");
        $pdo->exec("DROP TABLE IF EXISTS equipment_inventory");
    }
};
