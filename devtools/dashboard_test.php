<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Dashboard data test — checks every query the DashboardController runs.
 * DELETE after use.
 */
$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname=wms;charset=utf8mb4",'root','',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);

$tid = (int)$pdo->query("SELECT id FROM tenants WHERE status='active' LIMIT 1")->fetchColumn();

echo "<pre style='font:12px monospace;background:#111;color:#0f0;padding:16px'>";
echo "=== Dashboard Data Verification (tenant #$tid) ===\n\n";

$checks = [
    'revenue this month'        => "SELECT COALESCE(SUM(amount_minor),0) FROM payments WHERE tenant_id=$tid AND status='completed' AND YEAR(received_at)=YEAR(CURDATE()) AND MONTH(received_at)=MONTH(CURDATE())",
    'outstanding balance'       => "SELECT COALESCE(SUM(total_minor-paid_minor),0) FROM invoices WHERE tenant_id=$tid AND status IN ('sent','partially_paid','overdue') AND deleted_at IS NULL",
    'overdue invoices'          => "SELECT COUNT(*) FROM invoices WHERE tenant_id=$tid AND status='overdue' AND deleted_at IS NULL",
    'collections today'         => "SELECT COUNT(*) FROM collection_tasks WHERE tenant_id=$tid AND DATE(collected_at)=CURDATE() AND status='completed'",
    'scheduled today'           => "SELECT COUNT(*) FROM schedules WHERE tenant_id=$tid AND scheduled_date=CURDATE() AND status='scheduled'",
    'active subscriptions'      => "SELECT COUNT(*) FROM subscriptions WHERE tenant_id=$tid AND status='active'",
    'open tickets'              => "SELECT COUNT(*) FROM tickets WHERE tenant_id=$tid AND status NOT IN ('resolved','closed')",
    'pending payouts'           => "SELECT COUNT(*) FROM payout_batches WHERE tenant_id=$tid AND status='pending_approval'",
    'pending collectors'        => "SELECT COUNT(*) FROM collectors WHERE tenant_id=$tid AND status='active' AND deleted_at IS NULL",
    'customers total'           => "SELECT COUNT(*) FROM customers WHERE tenant_id=$tid AND deleted_at IS NULL",
    'waste this month (kg)'     => "SELECT COALESCE(SUM(weight_kg),0) FROM waste_records WHERE tenant_id=$tid AND MONTH(created_at)=MONTH(CURDATE()) AND YEAR(created_at)=YEAR(CURDATE())",
    'routes active'             => "SELECT COUNT(*) FROM routes WHERE tenant_id=$tid AND is_active=1 AND deleted_at IS NULL",
    'vehicles active'           => "SELECT COUNT(*) FROM vehicles WHERE tenant_id=$tid AND status='active' AND deleted_at IS NULL",
    'drivers active'            => "SELECT COUNT(*) FROM drivers WHERE tenant_id=$tid AND status='active' AND deleted_at IS NULL",
    'invoices total'            => "SELECT COUNT(*) FROM invoices WHERE tenant_id=$tid AND deleted_at IS NULL",
    'payments total'            => "SELECT COUNT(*) FROM payments WHERE tenant_id=$tid AND status='completed'",
    'waste records total'       => "SELECT COUNT(*) FROM waste_records WHERE tenant_id=$tid",
    'bins deployed'             => "SELECT COUNT(*) FROM bins WHERE tenant_id=$tid AND status='deployed'",
    'collectors active'         => "SELECT COUNT(*) FROM collectors WHERE tenant_id=$tid AND status='active'",
    'announcements published'   => "SELECT COUNT(*) FROM announcements WHERE tenant_id=$tid",
    'permits active'            => "SELECT COUNT(*) FROM permits WHERE tenant_id=$tid AND status='active'",
    'reward rules'              => "SELECT COUNT(*) FROM reward_rules WHERE tenant_id=$tid AND is_active=1",
    'notification templates'    => "SELECT COUNT(*) FROM notification_templates WHERE (tenant_id=$tid OR tenant_id IS NULL)",
    'zones'                     => "SELECT COUNT(*) FROM zones WHERE tenant_id=$tid AND is_active=1",
    'service plans'             => "SELECT COUNT(*) FROM service_plans WHERE tenant_id=$tid AND is_active=1",
];

foreach($checks as $label=>$query){
    $val = $pdo->query($query)->fetchColumn();
    $ok  = (int)$val > 0;
    echo ($ok ? "✓" : "⚠") . "  $label: $val\n";
}

echo "\n=== Recent activity feed check ===\n";
// Payments
$p = $pdo->query("SELECT COUNT(*) FROM payments WHERE tenant_id=$tid AND status='completed'")->fetchColumn();
echo "  payments: $p\n";
// Collection tasks
$ct = $pdo->query("SELECT COUNT(*) FROM collection_tasks WHERE tenant_id=$tid AND status='completed'")->fetchColumn();
echo "  completed tasks: $ct\n";
// Customers recently
$c7 = $pdo->query("SELECT COUNT(*) FROM customers WHERE tenant_id=$tid AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();
echo "  new customers (7d): $c7\n";

echo "\n=== Column spot-checks ===\n";
// DashboardController uses collected_at on collection_tasks
$cols = $pdo->query("SHOW COLUMNS FROM collection_tasks LIKE 'collected_at'")->fetchAll();
echo "  collection_tasks.collected_at: " . (count($cols)?'EXISTS':'MISSING') . "\n";
// uses received_at on payments
$cols2 = $pdo->query("SHOW COLUMNS FROM payments LIKE 'received_at'")->fetchAll();
echo "  payments.received_at: " . (count($cols2)?'EXISTS':'MISSING') . "\n";
// waste_records.recorded_at or created_at?
$cols3 = $pdo->query("SHOW COLUMNS FROM waste_records LIKE 'recorded_at'")->fetchAll();
$cols4 = $pdo->query("SHOW COLUMNS FROM waste_records LIKE 'created_at'")->fetchAll();
echo "  waste_records.recorded_at: " . (count($cols3)?'EXISTS':'MISSING') . "\n";
echo "  waste_records.created_at: " . (count($cols4)?'EXISTS':'MISSING') . "\n";
// schedules.status
$cols5 = $pdo->query("SHOW COLUMNS FROM schedules LIKE 'status'")->fetchAll();
echo "  schedules.status: " . (count($cols5)?'EXISTS':'MISSING') . "\n";
// payout_batches
$hasPb = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='wms' AND table_name='payout_batches'")->fetchColumn();
echo "  payout_batches table: " . ($hasPb?'EXISTS':'MISSING') . "\n";

echo "\n=== DONE ===\n";
echo "</pre>";
