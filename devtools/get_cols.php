<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$pdo=new PDO("mysql:host=127.0.0.1;port=3306;dbname=wms;charset=utf8mb4",'root','');
$tables=['waste_categories','service_plans','routes','drivers','bins','collectors',
    'vehicles','zones','properties','service_locations','subscriptions','collection_tasks',
    'waste_records','wallets','reward_rules','reward_catalogue','reward_points',
    'notification_templates','faqs','announcements','tickets','ticket_replies',
    'audit_logs','feature_flags','tenant_settings','permits','locales',
    'country_settings','admin_area_levels','admin_areas','aggregation_centres',
    'material_price_lists','compliance_templates','sorting_guide_items',
    'disposal_facilities','invoice_items','pickup_requests','dumping_reports'];
echo "<pre>";
foreach($tables as $t){
    $cols=$pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);
    echo "$t:\n  ".implode(', ',$cols)."\n\n";
}
echo "</pre>";
