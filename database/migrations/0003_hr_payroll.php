<?php

declare(strict_types=1);

/** HR records, attendance, leave and tenant payroll. */
return new class {
    public function up(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS hr_employee_profiles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            employee_number VARCHAR(40) NULL,
            department VARCHAR(100) NULL,
            job_title VARCHAR(120) NULL,
            hire_date DATE NULL,
            monthly_salary_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
            monthly_allowance_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
            monthly_deduction_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
            emergency_contact_name VARCHAR(150) NULL,
            emergency_contact_phone VARCHAR(30) NULL,
            notes TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_hr_employee (tenant_id,user_id),
            UNIQUE KEY uq_hr_employee_number (tenant_id,employee_number), KEY idx_hr_department (tenant_id,department),
            CONSTRAINT fk_hr_profile_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
            CONSTRAINT fk_hr_profile_user FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS hr_attendance (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            work_date DATE NOT NULL,
            status ENUM('present','late','absent','on_leave') NOT NULL,
            notes VARCHAR(500) NULL,
            recorded_by INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_hr_attendance (tenant_id,user_id,work_date), KEY idx_hr_attendance_date (tenant_id,work_date),
            CONSTRAINT fk_hr_attendance_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
            CONSTRAINT fk_hr_attendance_user FOREIGN KEY (user_id) REFERENCES users(id),
            CONSTRAINT fk_hr_attendance_recorder FOREIGN KEY (recorded_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS hr_leave_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            leave_type ENUM('annual','sick','compassionate','unpaid','other') NOT NULL DEFAULT 'annual',
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            reason VARCHAR(1000) NOT NULL,
            status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
            reviewed_by INT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            review_note VARCHAR(500) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_hr_leave_status (tenant_id,status,start_date), KEY idx_hr_leave_user (tenant_id,user_id,start_date),
            CONSTRAINT fk_hr_leave_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
            CONSTRAINT fk_hr_leave_user FOREIGN KEY (user_id) REFERENCES users(id),
            CONSTRAINT fk_hr_leave_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS payroll_runs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            period CHAR(7) NOT NULL,
            currency_code CHAR(3) NOT NULL DEFAULT 'KES',
            status ENUM('draft','pending_approval','approved','paid','cancelled') NOT NULL DEFAULT 'draft',
            employee_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            gross_total_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
            deduction_total_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
            net_total_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NOT NULL,
            submitted_at DATETIME NULL,
            approved_by INT UNSIGNED NULL,
            approved_at DATETIME NULL,
            paid_by INT UNSIGNED NULL,
            paid_at DATETIME NULL,
            payment_method VARCHAR(30) NULL,
            payment_reference VARCHAR(120) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_payroll_period (tenant_id,period), KEY idx_payroll_status (tenant_id,status),
            CONSTRAINT fk_payroll_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
            CONSTRAINT fk_payroll_creator FOREIGN KEY (created_by) REFERENCES users(id),
            CONSTRAINT fk_payroll_approver FOREIGN KEY (approved_by) REFERENCES users(id),
            CONSTRAINT fk_payroll_payer FOREIGN KEY (paid_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS payroll_items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            tenant_id INT UNSIGNED NOT NULL,
            payroll_run_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            employee_number VARCHAR(40) NULL,
            department VARCHAR(100) NULL,
            job_title VARCHAR(120) NULL,
            base_salary_minor BIGINT UNSIGNED NOT NULL,
            allowance_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
            deduction_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
            unpaid_leave_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            leave_deduction_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
            net_pay_minor BIGINT UNSIGNED NOT NULL,
            payment_reference VARCHAR(120) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_payroll_employee (payroll_run_id,user_id), KEY idx_payroll_item_user (tenant_id,user_id),
            CONSTRAINT fk_payroll_item_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
            CONSTRAINT fk_payroll_item_run FOREIGN KEY (payroll_run_id) REFERENCES payroll_runs(id),
            CONSTRAINT fk_payroll_item_user FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $permissions = [
            ['hr.employees.view','hr','View employee records'],['hr.employees.manage','hr','Manage employee records'],
            ['hr.attendance.view','hr','View attendance'],['hr.attendance.manage','hr','Record attendance'],
            ['hr.leave.view','hr','View leave requests'],['hr.leave.manage','hr','Review leave requests'],
            ['payroll.view','payroll','View payroll runs'],['payroll.manage','payroll','Prepare payroll runs'],
            ['payroll.approve','payroll','Approve payroll runs'],['payroll.pay','payroll','Mark payroll as paid'],
        ];
        $permissionInsert = $pdo->prepare("INSERT INTO permissions (`slug`,`group`,`label`) VALUES (?,?,?) ON DUPLICATE KEY UPDATE `group`=VALUES(`group`),`label`=VALUES(`label`)");
        foreach ($permissions as $permission) $permissionInsert->execute($permission);

        $assignments = [
            'hr_officer' => ['hr.employees.view','hr.employees.manage','hr.attendance.view','hr.attendance.manage','hr.leave.view','hr.leave.manage','payroll.view','payroll.manage'],
            'finance_officer' => ['payroll.view','payroll.approve','payroll.pay'],
            'manager' => ['hr.employees.view','hr.employees.manage','hr.attendance.view','hr.attendance.manage','hr.leave.view','hr.leave.manage','payroll.view','payroll.manage','payroll.approve','payroll.pay'],
        ];
        $grant = $pdo->prepare("INSERT IGNORE INTO role_permissions (role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p ON p.slug=? WHERE r.tenant_id IS NULL AND r.slug=?");
        foreach ($assignments as $role => $slugs) foreach ($slugs as $slug) $grant->execute([$slug,$role]);
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE IF EXISTS payroll_items');
        $pdo->exec('DROP TABLE IF EXISTS payroll_runs');
        $pdo->exec('DROP TABLE IF EXISTS hr_leave_requests');
        $pdo->exec('DROP TABLE IF EXISTS hr_attendance');
        $pdo->exec('DROP TABLE IF EXISTS hr_employee_profiles');
        $pdo->exec("DELETE FROM permissions WHERE slug LIKE 'hr.%' OR slug LIKE 'payroll.%'");
    }
};
