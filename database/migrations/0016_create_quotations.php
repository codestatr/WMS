<?php

declare(strict_types=1);

return new class {
    public function up(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS quotations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            quote_number VARCHAR(40) NULL,
            prospect_name VARCHAR(200) NOT NULL,
            prospect_email VARCHAR(254) NOT NULL,
            currency_code CHAR(3) NOT NULL DEFAULT 'KES',
            subtotal_minor BIGINT NOT NULL DEFAULT 0,
            total_minor BIGINT NOT NULL DEFAULT 0,
            message TEXT NULL,
            status ENUM('draft','sent','accepted','declined','expired') NOT NULL DEFAULT 'draft',
            valid_until DATE NULL,
            email_queued_at DATETIME NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_quotation_number (tenant_id, quote_number),
            KEY idx_quotation_tenant_status (tenant_id, status),
            CONSTRAINT fk_quotation_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS quotation_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            quotation_id INT UNSIGNED NOT NULL,
            description VARCHAR(300) NOT NULL,
            quantity DECIMAL(10,3) NOT NULL DEFAULT 1.000,
            unit_price_minor BIGINT NOT NULL,
            total_minor BIGINT NOT NULL,
            sort_order SMALLINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_quotation_item_quote (quotation_id),
            CONSTRAINT fk_quotation_item_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
            CONSTRAINT fk_quotation_item_quote FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE IF EXISTS quotation_items');
        $pdo->exec('DROP TABLE IF EXISTS quotations');
    }
};
