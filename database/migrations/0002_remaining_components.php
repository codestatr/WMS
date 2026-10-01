<?php

declare(strict_types=1);

/** Persist county levy calculations and driver end-of-day reports. */
return new class {
    public function up(PDO $pdo): void
    {
        $columns = $pdo->query("SHOW COLUMNS FROM waste_records")->fetchAll(PDO::FETCH_COLUMN);
        foreach ([
            'levy_amount_minor' => "ALTER TABLE waste_records ADD levy_amount_minor BIGINT NOT NULL DEFAULT 0",
            'levy_rule_id' => "ALTER TABLE waste_records ADD levy_rule_id INT UNSIGNED NULL",
            'levy_calculated_at' => "ALTER TABLE waste_records ADD levy_calculated_at DATETIME NULL",
        ] as $column => $sql) {
            if (!in_array($column, $columns, true)) $pdo->exec($sql);
        }

        $batchColumns = $pdo->query("SHOW COLUMNS FROM payout_batches")->fetchAll(PDO::FETCH_COLUMN);
        foreach ([
            'reference' => "ALTER TABLE payout_batches ADD reference VARCHAR(80) NULL",
            'period_start' => "ALTER TABLE payout_batches ADD period_start DATE NULL",
            'period_end' => "ALTER TABLE payout_batches ADD period_end DATE NULL",
            'paid_at' => "ALTER TABLE payout_batches ADD paid_at DATETIME NULL",
        ] as $column => $sql) {
            if (!in_array($column, $batchColumns, true)) $pdo->exec($sql);
        }
        $pdo->exec("ALTER TABLE payout_batches MODIFY status ENUM('draft','pending_approval','approved','processing','completed','paid','partial','failed','cancelled') NOT NULL DEFAULT 'draft'");

        $itemColumns = $pdo->query("SHOW COLUMNS FROM payout_items")->fetchAll(PDO::FETCH_COLUMN);
        foreach ([
            'payout_batch_id' => "ALTER TABLE payout_items ADD payout_batch_id INT UNSIGNED NULL",
            'collector_phone' => "ALTER TABLE payout_items ADD collector_phone VARCHAR(30) NULL",
            'earning_ids' => "ALTER TABLE payout_items ADD earning_ids TEXT NULL",
            'error_message' => "ALTER TABLE payout_items ADD error_message VARCHAR(500) NULL",
            'paid_at' => "ALTER TABLE payout_items ADD paid_at DATETIME NULL",
            'payment_method' => "ALTER TABLE payout_items ADD payment_method VARCHAR(40) NULL",
            'paid_by' => "ALTER TABLE payout_items ADD paid_by INT UNSIGNED NULL",
        ] as $column => $sql) {
            if (!in_array($column, $itemColumns, true)) $pdo->exec($sql);
        }
        $pdo->exec("ALTER TABLE payout_items MODIFY status ENUM('pending','processing','sent','paid','completed','failed','reversed') NOT NULL DEFAULT 'pending'");

        $earningColumns = $pdo->query("SHOW COLUMNS FROM collector_earnings")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('payout_batch_id', $earningColumns, true)) {
            $pdo->exec('ALTER TABLE collector_earnings ADD payout_batch_id INT UNSIGNED NULL');
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS driver_end_of_day_reports (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            driver_id INT UNSIGNED NOT NULL,
            report_date DATE NOT NULL,
            odometer_end DECIMAL(10,1) NULL,
            cash_collected_minor BIGINT NOT NULL DEFAULT 0,
            notes TEXT NULL,
            submitted_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_driver_eod (tenant_id,driver_id,report_date),
            KEY idx_driver_eod_date (tenant_id,report_date),
            CONSTRAINT fk_deod_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
            CONSTRAINT fk_deod_driver FOREIGN KEY (driver_id) REFERENCES drivers(id),
            CONSTRAINT fk_deod_user FOREIGN KEY (submitted_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS platform_subscriptions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            amount_minor BIGINT NOT NULL DEFAULT 0,
            currency_code CHAR(3) NOT NULL DEFAULT 'KES',
            next_invoice_date DATE NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_platform_subscription_tenant (tenant_id),
            CONSTRAINT fk_platform_subscription_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS platform_invoices (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            due_date DATE NOT NULL,
            amount_minor BIGINT NOT NULL,
            currency_code CHAR(3) NOT NULL DEFAULT 'KES',
            status ENUM('unpaid','paid','void') NOT NULL DEFAULT 'unpaid',
            payment_reference VARCHAR(150) NULL,
            paid_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_platform_invoice_period (tenant_id,period_start),
            CONSTRAINT fk_platform_invoice_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE IF EXISTS driver_end_of_day_reports');
        $pdo->exec('DROP TABLE IF EXISTS platform_invoices');
        $pdo->exec('DROP TABLE IF EXISTS platform_subscriptions');
        $pdo->exec("ALTER TABLE payout_items MODIFY status ENUM('pending','sent','completed','failed','reversed') NOT NULL DEFAULT 'pending'");
        $pdo->exec("ALTER TABLE payout_batches MODIFY status ENUM('draft','pending_approval','approved','processing','completed','failed','cancelled') NOT NULL DEFAULT 'draft'");
        $columns = $pdo->query("SHOW COLUMNS FROM waste_records")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['levy_calculated_at', 'levy_rule_id', 'levy_amount_minor'] as $column) {
            if (in_array($column, $columns, true)) $pdo->exec("ALTER TABLE waste_records DROP COLUMN `{$column}`");
        }
    }
};
