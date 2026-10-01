<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname=wms;charset=utf8mb4",'root','',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);

$tables = ['waste_categories','service_plans','routes','drivers','bins','collectors',
           'aggregation_centres','compliance_templates','sorting_guide_items','disposal_facilities',
           'invoice_items','pickup_requests','dumping_reports','reward_rules','reward_catalogue',
           'notification_templates','faqs','announcements','tickets','ticket_replies','audit_logs',
           'feature_flags','tenant_settings','permits','locales','country_settings','admin_area_levels',
           'admin_areas','vehicles','zones','properties','service_locations','subscriptions',
           'collection_tasks','waste_records','wallets','reward_points'];

echo "<pre style='font:12px monospace;background:#111;color:#0f0;padding:16px'>";
foreach($tables as $t){
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);
        echo "$t: " . implode(', ',$cols) . "\n";
    } catch(Exception $e){
        echo "$t: ERROR - " . $e->getMessage() . "\n";
    }
}
echo "</pre>";
