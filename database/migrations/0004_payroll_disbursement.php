<?php

declare(strict_types=1);

/** Adds payroll disbursement details and approved unpaid-leave calculation fields. */
return new class {
    public function up(PDO $pdo): void
    {
        $runColumns=array_column($pdo->query('SHOW COLUMNS FROM payroll_runs')->fetchAll(PDO::FETCH_ASSOC),'Field');
        foreach([
            'payment_method'=>'ALTER TABLE payroll_runs ADD payment_method VARCHAR(30) NULL',
            'payment_reference'=>'ALTER TABLE payroll_runs ADD payment_reference VARCHAR(120) NULL',
        ] as $name=>$sql) if(!in_array($name,$runColumns,true))$pdo->exec($sql);

        $itemColumns=array_column($pdo->query('SHOW COLUMNS FROM payroll_items')->fetchAll(PDO::FETCH_ASSOC),'Field');
        foreach([
            'unpaid_leave_days'=>'ALTER TABLE payroll_items ADD unpaid_leave_days SMALLINT UNSIGNED NOT NULL DEFAULT 0',
            'leave_deduction_minor'=>'ALTER TABLE payroll_items ADD leave_deduction_minor BIGINT UNSIGNED NOT NULL DEFAULT 0',
        ] as $name=>$sql) if(!in_array($name,$itemColumns,true))$pdo->exec($sql);
    }

    public function down(PDO $pdo): void
    {
        $pdo->exec('ALTER TABLE payroll_items DROP COLUMN leave_deduction_minor, DROP COLUMN unpaid_leave_days');
        $pdo->exec('ALTER TABLE payroll_runs DROP COLUMN payment_reference, DROP COLUMN payment_method');
    }
};
