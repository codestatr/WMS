<?php

declare(strict_types=1);

return new class {
    public function up(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS hr_employee_imports (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            file_path VARCHAR(500) NOT NULL,
            original_filename VARCHAR(255) NOT NULL,
            next_offset BIGINT UNSIGNED NOT NULL DEFAULT 0,
            total_rows INT UNSIGNED NOT NULL DEFAULT 0,
            processed_rows INT UNSIGNED NOT NULL DEFAULT 0,
            imported_rows INT UNSIGNED NOT NULL DEFAULT 0,
            skipped_rows INT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM('queued','processing','completed','failed') NOT NULL DEFAULT 'queued',
            errors_json MEDIUMTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            finished_at DATETIME NULL,
            PRIMARY KEY (id), KEY idx_hr_import_tenant (tenant_id,created_at),
            CONSTRAINT fk_hr_import_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
            CONSTRAINT fk_hr_import_user FOREIGN KEY (created_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE IF EXISTS hr_employee_imports');
    }
};
