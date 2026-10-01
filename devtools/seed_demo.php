<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * WMS Full Demo Seeder — uses exact DB column names from schema
 * Run only in a disposable local database after reviewing the target tenant.
 */
ini_set('display_errors','1'); error_reporting(E_ALL);
set_time_limit(300);

$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname=wms;charset=utf8mb4",'root','',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);

$tid = (int)$pdo->query("SELECT id FROM tenants WHERE status='active' LIMIT 1")->fetchColumn();
if(!$tid) die("No active tenant.\n");

function q($pdo,$v){ return $pdo->quote((string)$v); }
function step(string $s){ echo strip_tags($s)."\n"; }
function seed_uid(): string{
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0,0xffff),mt_rand(0,0xffff),mt_rand(0,0xffff),mt_rand(0,0x0fff)|0x4000,
        mt_rand(0,0x3fff)|0x8000,mt_rand(0,0xffff),mt_rand(0,0xffff),mt_rand(0,0xffff));
}

echo "<pre style='font:13px monospace;background:#0a1628;color:#4ade80;padding:20px'>\n";
step("=== WMS Demo Seeder ===");
step("Tenant #$tid\n");

// ── Permissions ───────────────────────────────────────────────────────────────
step("→ Permissions...");
$perms=[
    ['customers','customers.view','View customers'],['customers','customers.create','Create customers'],
    ['customers','customers.edit','Edit customers'],['customers','customers.delete','Delete customers'],
    ['customers','customers.export','Export customers'],
    ['properties','properties.view','View properties'],['properties','properties.manage','Manage properties'],
    ['plans','plans.view','View plans'],['plans','plans.manage','Manage plans'],
    ['subscriptions','subscriptions.view','View subscriptions'],['subscriptions','subscriptions.manage','Manage subscriptions'],
    ['invoices','invoices.view','View invoices'],['invoices','invoices.create','Create invoices'],
    ['invoices','invoices.void','Void invoices'],['invoices','invoices.export','Export invoices'],
    ['payments','payments.view','View payments'],['payments','payments.record','Record payments'],
    ['routes','routes.view','View routes'],['routes','routes.manage','Manage routes'],
    ['collection','collection.view','View tasks'],['collection','collection.manage','Manage tasks'],
    ['fleet','fleet.view','View vehicles'],['fleet','fleet.manage','Manage vehicles'],
    ['waste','waste.view','View waste'],['waste','waste.manage','Manage waste'],
    ['billing','billing.view','View billing'],['billing','billing.manage','Manage billing'],
    ['collectors','collectors.view','View collectors'],['collectors','collectors.manage','Manage collectors'],
    ['payouts','payouts.view','View payouts'],['payouts','payouts.manage','Manage payouts'],
    ['payouts','payouts.approve','Approve payouts'],
    ['cash','cash.view','View cash'],['cash','cash.confirm','Confirm cash'],
    ['support','support.view','View tickets'],['support','support.manage','Manage tickets'],
    ['reports','reports.view','View reports'],
    ['settings','settings.view','View settings'],['settings','settings.manage','Change settings'],
    ['settings','users.view','View users'],['settings','users.manage','Manage users'],
    ['audit','audit.view','View audit'],
    ['privacy','privacy.view','View privacy'],['privacy','privacy.manage','Manage privacy'],
    ['announcements','announcements.view','View announcements'],['announcements','announcements.manage','Manage announcements'],
    ['rewards','rewards.view','View rewards'],['rewards','rewards.manage','Manage rewards'],['rewards','rewards.fulfil','Fulfil rewards'],
    ['permits','permits.view','View permits'],['permits','permits.manage','Manage permits'],
    ['levies','levies.view','View levies'],['levies','levies.manage','Manage levies'],
    ['aggregation','aggregation.view','View aggregation'],['aggregation','aggregation.manage','Manage aggregation'],
    ['custody','custody.view','View custody'],['custody','custody.manage','Manage custody'],['custody','custody.dispose','Dispose custody'],
    ['epr','epr.view','View EPR'],['epr','epr.manage','Manage EPR'],['epr','epr.verify','Verify EPR'],
    ['translations','translations.view','View translations'],['translations','translations.edit','Edit translations'],['translations','translations.approve','Approve translations'],
    ['iot','iot.view','View IoT'],['iot','iot.manage','Manage IoT'],['iot','iot.acknowledge_alerts','Acknowledge IoT'],
    ['api','api_tokens.view','View API tokens'],['api','api_tokens.manage','Manage API tokens'],
    ['county','county.view','County dashboard'],['platform','platform.admin','Platform admin'],
];
foreach($perms as [$grp,$slug,$lbl]){
    $pdo->exec("INSERT IGNORE INTO permissions (slug,`group`,label) VALUES(".q($pdo,$slug).",".q($pdo,$grp).",".q($pdo,$lbl).")");
}
$roleId=(int)$pdo->query("SELECT id FROM roles WHERE tenant_id=$tid AND slug='super_admin' LIMIT 1")->fetchColumn();
if($roleId){
    foreach($pdo->query("SELECT id FROM permissions")->fetchAll(PDO::FETCH_COLUMN) as $pid){
        $pdo->exec("INSERT IGNORE INTO role_permissions (role_id,permission_id) VALUES($roleId,$pid)");
    }
}
step("✓ Permissions: ".(int)$pdo->query("SELECT COUNT(*) FROM permissions")->fetchColumn()." assigned to super_admin");

// ── Locales ───────────────────────────────────────────────────────────────────
step("→ Locales...");
$locs=[['en','English','English','Latn','ltr',1,'nplurals=2; plural=(n!=1);'],
       ['sw','Swahili','Kiswahili','Latn','ltr',1,'nplurals=2; plural=(n!=1);'],
       ['rw','Kinyarwanda','Ikinyarwanda','Latn','ltr',2,'nplurals=2; plural=(n>1);'],
       ['fr','French','Français','Latn','ltr',2,'nplurals=2; plural=(n>1);'],
       ['am','Amharic','አማርኛ','Ethi','ltr',3,'nplurals=2; plural=(n>1);']];
foreach($locs as [$code,$en,$nat,$script,$dir,$tier,$plural]){
    $pdo->exec("INSERT IGNORE INTO locales (code,name_en,name_native,script,direction,tier,plural_forms,enabled,created_at)
        VALUES(".q($pdo,$code).",".q($pdo,$en).",".q($pdo,$nat).",".q($pdo,$script).",".q($pdo,$dir).",$tier,".q($pdo,$plural).",1,NOW())");
}
step("✓ Locales: ".count($locs));

// ── Waste categories ──────────────────────────────────────────────────────────
step("→ Waste categories...");
$cats=[
    ['General Waste','#6B7280','trash',0,0],['Recyclables','#10B981','recycle',0,1],
    ['Organic / Compost','#84CC16','leaf',0,2],['Hazardous','#EF4444','warning',1,3],
    ['E-Waste','#3B82F6','laptop',0,4],['Bulky Items','#8B5CF6','box',0,5],
    ['Garden Waste','#22C55E','tree',0,6],['Medical Waste','#F97316','medical',1,7],
    ['Paper / Cardboard','#F59E0B','file',0,8],['Glass','#06B6D4','circle',0,9],
    ['Metal / Scrap','#8B5CF6','tool',0,10],['Plastics','#3B82F6','package',0,11],
];
foreach($cats as [$name,$color,$icon,$hazard,$sort]){
    $slug=strtolower(preg_replace('/[^a-z0-9]+/i','-',$name));
    $pdo->exec("INSERT IGNORE INTO waste_categories (tenant_id,name,color,icon,is_hazardous,is_active,sort_order,slug,created_at)
        VALUES($tid,".q($pdo,$name).",".q($pdo,$color).",".q($pdo,$icon).",$hazard,1,$sort,".q($pdo,$slug).",NOW())");
}
step("✓ Categories: ".count($cats));

// ── Country settings ──────────────────────────────────────────────────────────
step("→ Country settings...");
$pdo->exec("INSERT IGNORE INTO country_settings (iso2,name,currency_code,default_locale,timezone,config_path,is_skeleton) VALUES
    ('KE','Kenya','KES','sw','Africa/Nairobi','config/countries/KE.php',0),
    ('UG','Uganda','UGX','en','Africa/Kampala','config/countries/UG.php',1),
    ('TZ','Tanzania','TZS','sw','Africa/Dar_es_Salaam','config/countries/TZ.php',1),
    ('RW','Rwanda','RWF','rw','Africa/Kigali','config/countries/RW.php',1)");
$pdo->exec("INSERT IGNORE INTO admin_area_levels (country,level,label_key,label_en) VALUES
    ('KE',1,'county','County'),('KE',2,'sub_county','Sub-county'),('KE',3,'ward','Ward')");
step("✓ Country settings seeded");

// ── Zones ─────────────────────────────────────────────────────────────────────
step("→ Zones...");
$zoneNames=['Zone 1 - Nairobi CBD','Zone 2 - Westlands','Zone 3 - Karen','Zone 4 - Eastlands','Zone 5 - Industrial Area'];
$zoneIds=[];
foreach($zoneNames as $zn){
    $pdo->exec("INSERT IGNORE INTO zones (tenant_id,name,is_active,created_at,updated_at) VALUES($tid,".q($pdo,$zn).",1,NOW(),NOW())");
    $zoneIds[]=(int)$pdo->query("SELECT id FROM zones WHERE tenant_id=$tid AND name=".q($pdo,$zn)." LIMIT 1")->fetchColumn();
}
step("✓ Zones: ".count($zoneIds));

// ── Vehicles ──────────────────────────────────────────────────────────────────
step("→ Vehicles...");
$vehs=[
    ['KBZ 123A','truck','Isuzu','NPR',2020,8000],
    ['KDA 456B','truck','Mitsubishi','Canter',2019,5000],
    ['KDB 789C','van','Toyota','Hiace',2021,1500],
    ['KCB 321D','compactor','Mercedes','Actros',2022,15000],
    ['KCC 654E','pickup','Toyota','Hilux',2021,1200],
];
$vehicleIds=[];
foreach($vehs as [$reg,$type,$make,$model,$year,$cap]){
    $pdo->exec("INSERT IGNORE INTO vehicles (tenant_id,registration,type,make,model,year,capacity_kg,status,created_at,updated_at)
        VALUES($tid,".q($pdo,$reg).",".q($pdo,$type).",".q($pdo,$make).",".q($pdo,$model).",$year,$cap,'active',NOW(),NOW())");
    $vehicleIds[]=(int)$pdo->query("SELECT id FROM vehicles WHERE tenant_id=$tid AND registration=".q($pdo,$reg)." LIMIT 1")->fetchColumn();
}
step("✓ Vehicles: ".count($vehicleIds));

// ── Roles for drivers/collectors ──────────────────────────────────────────────
foreach(['driver','collector','customer_portal'] as $slug){
    $pdo->exec("INSERT IGNORE INTO roles (tenant_id,name,slug,is_system,created_at)
        VALUES($tid,".q($pdo,ucfirst($slug)).",".q($pdo,$slug).",0,NOW())");
}
$driverRoleId=(int)$pdo->query("SELECT id FROM roles WHERE tenant_id=$tid AND slug='driver' LIMIT 1")->fetchColumn();
$collectorRoleId=(int)$pdo->query("SELECT id FROM roles WHERE tenant_id=$tid AND slug='collector' LIMIT 1")->fetchColumn();
step("✓ Extra roles created");

// ── Drivers ───────────────────────────────────────────────────────────────────
step("→ Drivers...");
$driverData=[
    ['James Kariuki','+254710001001','DL-KE-001001','CE'],
    ['Mary Wanjiku','+254710001002','DL-KE-001002','B'],
    ['Peter Odhiambo','+254710001003','DL-KE-001003','CE'],
];
$driverIds=[];
foreach($driverData as [$name,$phone,$lic,$cls]){
    $email=strtolower(str_replace(' ','.',explode(' ',$name)[0])).rand(10,99).'@wms.local';
    $pdo->exec("INSERT IGNORE INTO users (tenant_id,uuid,name,email,phone,password_hash,role_id,status,email_verified_at,created_at,updated_at)
        VALUES($tid,".q($pdo,seed_uid()).","."".q($pdo,$name).",".q($pdo,$email).",".q($pdo,$phone).",
        '".password_hash('Driver@1234',PASSWORD_BCRYPT)."',$driverRoleId,'active',NOW(),NOW(),NOW())");
    $userId=(int)$pdo->query("SELECT id FROM users WHERE tenant_id=$tid AND phone=".q($pdo,$phone)." LIMIT 1")->fetchColumn();
    $pdo->exec("INSERT IGNORE INTO drivers (tenant_id,user_id,phone,licence_number,licence_class,status,created_at,updated_at)
        VALUES($tid,$userId,".q($pdo,$phone).",".q($pdo,$lic).",".q($pdo,$cls).",'active',NOW(),NOW())");
    $driverIds[]=(int)$pdo->query("SELECT id FROM drivers WHERE tenant_id=$tid AND phone=".q($pdo,$phone)." LIMIT 1")->fetchColumn();
}
step("✓ Drivers: ".count($driverIds));

// ── Service plans ─────────────────────────────────────────────────────────────
step("→ Service plans...");
$plans=[
    ['Basic Weekly','weekly','monthly','subscription',50000],
    ['Standard Bi-weekly','biweekly','monthly','subscription',80000],
    ['Premium Weekly','weekly','monthly','subscription',120000],
    ['Business Daily','daily','monthly','subscription',200000],
    ['Pay Per Pickup','weekly','monthly','pay_per_pickup',15000],
];
$planIds=[];
foreach($plans as [$name,$freq,$billing,$model,$price]){
    $pdo->exec("INSERT IGNORE INTO service_plans (tenant_id,name,frequency,billing_cycle,payment_model,price_minor,currency_code,is_active,sort_order,created_at,updated_at)
        VALUES($tid,".q($pdo,$name).",".q($pdo,$freq).",".q($pdo,$billing).",".q($pdo,$model).",$price,'KES',1,0,NOW(),NOW())");
    $planIds[]=(int)$pdo->query("SELECT id FROM service_plans WHERE tenant_id=$tid AND name=".q($pdo,$name)." LIMIT 1")->fetchColumn();
}
step("✓ Plans: ".count($planIds));

// ── Routes ────────────────────────────────────────────────────────────────────
step("→ Routes...");
$routeData=[
    ['CBD Morning Route',$zoneIds[0]??0,$vehicleIds[0]??0,$driverIds[0]??0],
    ['Westlands Afternoon',$zoneIds[1]??0,$vehicleIds[1]??0,$driverIds[1]??0],
    ['Karen Evening',$zoneIds[2]??0,$vehicleIds[2]??0,$driverIds[2]??0],
    ['Eastlands Morning',$zoneIds[3]??0,$vehicleIds[3]??0,$driverIds[0]??0],
    ['Industrial Route',$zoneIds[4]??0,$vehicleIds[4]??0,$driverIds[1]??0],
];
$routeIds=[];
foreach($routeData as [$name,$zid,$vid,$did]){
    $pdo->exec("INSERT IGNORE INTO routes (tenant_id,name,zone_id,vehicle_id,driver_id,is_active,created_at,updated_at)
        VALUES($tid,".q($pdo,$name).",$zid,$vid,$did,1,NOW(),NOW())");
    $routeIds[]=(int)$pdo->query("SELECT id FROM routes WHERE tenant_id=$tid AND name=".q($pdo,$name)." LIMIT 1")->fetchColumn();
}
step("✓ Routes: ".count($routeIds));

// ── Customers ─────────────────────────────────────────────────────────────────
step("→ Customers...");
$custData=[
    ['Alice Mwangi','household','+254720101001','alice@gmail.com'],
    ['Bob Kamau','household','+254720101002','bob@yahoo.com'],
    ['Cynthia Oloo','household','+254720101003','cynthia@hotmail.com'],
    ['David Mutua','household','+254720101004',null],
    ['Grace Njoroge','household','+254720101005','grace@gmail.com'],
    ['Nairobi Supermarket','business','+254720101006','accounts@nairobisupermarket.co.ke'],
    ['Westgate Mall','business','+254720101007','waste@westgate.co.ke'],
    ['Kenya Medical Centre','institution','+254720101008','admin@kmc.co.ke'],
    ['St. Joseph School','institution','+254720101009','bursar@stjoseph.edu'],
    ['James Otieno','household','+254720101010',null],
    ['Faith Cherono','household','+254720101011','faith@gmail.com'],
    ['Patrick Njuguna','household','+254720101012',null],
    ['Amina Hassan','household','+254720101013','amina@gmail.com'],
    ['TechHub Nairobi','business','+254720101014','finance@techhub.co.ke'],
    ['Green Apartments','business','+254720101015','manager@greenapts.co.ke'],
];
$customerIds=[];
foreach($custData as [$name,$type,$phone,$email]){
    $pdo->exec("INSERT IGNORE INTO customers (tenant_id,uuid,name,type,phone,email,status,language,registered_via,source,created_at,updated_at)
        VALUES($tid,".q($pdo,seed_uid()).",".q($pdo,$name).",".q($pdo,$type).",".q($pdo,$phone).",".
        ($email?q($pdo,$email):"NULL").",'active','en','web','demo',NOW(),NOW())");
    $customerIds[]=(int)$pdo->query("SELECT id FROM customers WHERE tenant_id=$tid AND phone=".q($pdo,$phone)." LIMIT 1")->fetchColumn();
}
step("✓ Customers: ".count($customerIds));

// ── Properties & Service locations ────────────────────────────────────────────
step("→ Properties & service locations...");
$slIds=[];
foreach($customerIds as $i=>$cid){
    // Property
    $pdo->exec("INSERT IGNORE INTO properties (tenant_id,customer_id,landmark,lat,lng,billing_mode,source,created_at,updated_at)
        VALUES($tid,$cid,".q($pdo,'Property '.($i+1)).",".(-1.28-($i*0.01)).",".
        (36.8+($i*0.01)).",'landlord','demo',NOW(),NOW())");
    $propId=(int)$pdo->lastInsertId();
    // Service location
    $pdo->exec("INSERT IGNORE INTO service_locations (tenant_id,customer_id,property_id,label,lat,lng,is_primary,created_at,updated_at)
        VALUES($tid,$cid,".($propId?$propId:"NULL").",'Main',".(-1.28-($i*0.01)).",".
        (36.8+($i*0.01)).",1,NOW(),NOW())");
    $slIds[$cid]=(int)$pdo->lastInsertId();
}
step("✓ Properties & locations: ".count($slIds));

// ── Subscriptions ─────────────────────────────────────────────────────────────
step("→ Subscriptions...");
$subStatuses=['active','active','active','active','active','active','active','active','paused','cancelled','active','active','active','paused','active'];
$subIds=[];
foreach($customerIds as $i=>$cid){
    $planId=$planIds[$i%count($planIds)];
    $status=$subStatuses[$i]??'active';
    $slId=$slIds[$cid]??null;
    $start=date('Y-m-d',strtotime('-'.rand(3,18).' months'));
    $nextBill=date('Y-m-d',strtotime('first day of next month'));
    $pdo->exec("INSERT IGNORE INTO subscriptions (tenant_id,customer_id,plan_id,service_location_id,status,start_date,next_billing,auto_renew,grace_days,currency_code,created_at,updated_at)
        VALUES($tid,$cid,$planId,".($slId?$slId:"NULL").",".q($pdo,$status).",".q($pdo,$start).",".
        q($pdo,$nextBill).",1,7,'KES',NOW(),NOW())");
    $subIds[]=(int)$pdo->lastInsertId();
}
step("✓ Subscriptions: ".count($subIds));

// ── Invoices & payments ───────────────────────────────────────────────────────
step("→ Invoices & payments...");
$invSeq=(int)$pdo->query("SELECT invoice_next_seq FROM tenants WHERE id=$tid LIMIT 1")->fetchColumn();
$invCount=0; $payCount=0;
foreach(array_slice($customerIds,0,12) as $i=>$cid){
    for($m=1;$m<=rand(2,4);$m++){
        $issueDate=date('Y-m-d',strtotime("-{$m} months"));
        $dueDate=date('Y-m-d',strtotime($issueDate.' +14 days'));
        $amount=$planIds[$i%count($planIds)]?[50000,80000,120000,200000,15000][$i%5]:60000;
        $invNum='INV-'.date('Y',strtotime($issueDate)).'-'.str_pad((string)$invSeq,5,'0',STR_PAD_LEFT);
        $invSeq++;
        $isPaid=$m>1||rand(0,1);
        $status=$isPaid?'paid':($dueDate<date('Y-m-d')?'overdue':'sent');
        $paid=$isPaid?$amount:0;
        $pdo->exec("INSERT IGNORE INTO invoices (tenant_id,uuid,customer_id,invoice_number,status,total_minor,paid_minor,currency_code,issued_at,due_date,tax_invoice_status,created_at,updated_at)
            VALUES($tid,".q($pdo,seed_uid()).",$cid,".q($pdo,$invNum).",".q($pdo,$status).",$amount,$paid,'KES',".
            q($pdo,$issueDate).",".q($pdo,$dueDate).",'not_required',NOW(),NOW())");
        $invId=(int)$pdo->lastInsertId();
        // Invoice item
        $pdo->exec("INSERT IGNORE INTO invoice_items (tenant_id,invoice_id,description,quantity,unit_price_minor,total_minor,sort_order,created_at)
            VALUES($tid,$invId,".q($pdo,'Waste Collection Service - '.date('M Y',strtotime($issueDate))).",1,$amount,$amount,1,NOW())");
        // Payment
        if($isPaid&&$invId){
            $pdo->exec("INSERT IGNORE INTO payments (tenant_id,customer_id,invoice_id,amount_minor,currency_code,method,status,provider_ref,received_at,created_at,updated_at)
                VALUES($tid,$cid,$invId,$amount,'KES','mobile_money','completed',".
                q($pdo,'MPE'.rand(100000,999999)).",".q($pdo,date('Y-m-d H:i:s',strtotime($dueDate.' -2 days'))).",NOW(),NOW())");
            $payCount++;
        }
        $invCount++;
    }
}
$pdo->exec("UPDATE tenants SET invoice_next_seq=$invSeq WHERE id=$tid");
step("✓ Invoices: $invCount, Payments: $payCount");

// ── Wallets ───────────────────────────────────────────────────────────────────
step("→ Wallets...");
foreach(array_slice($customerIds,0,10) as $cid){
    $pdo->exec("INSERT IGNORE INTO wallets (tenant_id,customer_id,currency_code,balance_minor,created_at,updated_at)
        VALUES($tid,$cid,'KES',".rand(0,100000).",NOW(),NOW())");
}
step("✓ Wallets seeded");

// ── Disposal facility ─────────────────────────────────────────────────────────
step("→ Disposal facility...");
$pdo->exec("INSERT IGNORE INTO disposal_facilities (tenant_id,name,type,is_active,created_at,updated_at)
    VALUES($tid,'Dandora Landfill','landfill',1,NOW(),NOW()),
           ($tid,'Nairobi Recycling Plant','recycling_centre',1,NOW(),NOW()),
           ($tid,'Ruai Composting Facility','composting',1,NOW(),NOW())");
$facId=(int)$pdo->query("SELECT id FROM disposal_facilities WHERE tenant_id=$tid LIMIT 1")->fetchColumn();
step("✓ Facilities seeded");

// ── Schedules & Collection Tasks ──────────────────────────────────────────────
step("→ Schedules & tasks...");
$schedCount=0; $taskCount=0;
foreach(array_slice($routeIds,0,3) as $rid){
    for($d=-21;$d<=14;$d+=7){
        $sd=date('Y-m-d',strtotime("$d days"));
        $ss=$d<0?'completed':($d===0?'in_progress':'scheduled');
        $pdo->exec("INSERT IGNORE INTO schedules (tenant_id,route_id,scheduled_date,status,created_at,updated_at)
            VALUES($tid,$rid,".q($pdo,$sd).",".q($pdo,$ss).",NOW(),NOW())");
        $schedId=(int)$pdo->lastInsertId();
        $schedCount++;
        foreach(array_slice($customerIds,0,5) as $cid){
            $slId=$slIds[$cid]??null;
            if(!$slId) continue;
            $ts=$d<-7?'completed':($d<0?(rand(0,4)?'completed':'missed'):'pending');
            $ca=$ts==='completed'?q($pdo,$sd.' '.rand(6,14).':'.rand(0,59).':00'):"NULL";
            $wkg=$ts==='completed'?round(rand(5,50)/10,1):0;
            $pdo->exec("INSERT IGNORE INTO collection_tasks (tenant_id,schedule_id,service_location_id,status,weight_kg,collected_at,source,created_at,updated_at)
                VALUES($tid,$schedId,$slId,".q($pdo,$ts).",$wkg,$ca,'system',NOW(),NOW())");
            $taskCount++;
        }
    }
}
step("✓ Schedules: $schedCount, Tasks: $taskCount");

// ── Waste Records ─────────────────────────────────────────────────────────────
step("→ Waste records...");
$catIds=$pdo->query("SELECT id FROM waste_categories WHERE tenant_id=$tid ORDER BY id LIMIT 8")->fetchAll(PDO::FETCH_COLUMN);
$wCount=0;
for($d=0;$d<30;$d++){
    $date=date('Y-m-d',strtotime("-$d days"));
    $catId=$catIds[$d%count($catIds)];
    $wkg=round(rand(500,8000)/10,1);
    $vid=$vehicleIds[$d%count($vehicleIds)]??null;
    $did=$driverIds[$d%count($driverIds)]??null;
    $pdo->exec("INSERT IGNORE INTO waste_records (tenant_id,waste_category_id,trip_date,weight_kg,facility_id,vehicle_id,driver_id,weight_source,source,created_by,created_at,updated_at)
        VALUES($tid,$catId,".q($pdo,$date).",$wkg,$facId,".($vid?$vid:"NULL").",".($did?$did:"NULL").",'manual','system',1,NOW(),NOW())");
    $wCount++;
}
step("✓ Waste records: $wCount");

// ── Bins ──────────────────────────────────────────────────────────────────────
step("→ Bins...");
$binSizes=[120,240,660,1100];
for($i=1;$i<=12;$i++){
    $code='BIN-'.str_pad((string)$i,4,'0',STR_PAD_LEFT);
    $size=$binSizes[$i%count($binSizes)];
    $cid=$customerIds[$i%count($customerIds)];
    $slId=$slIds[$cid]??null;
    $pdo->exec("INSERT IGNORE INTO bins (tenant_id,code,type,size_litres,status,fill_level_pct,service_location_id,deployed_at,created_at,updated_at)
        VALUES($tid,".q($pdo,$code).",'standard',$size,'deployed',".
        rand(10,85).",".($slId?$slId:"NULL").",NOW(),NOW(),NOW())");
}
step("✓ Bins: 12");

// ── Collectors ────────────────────────────────────────────────────────────────
step("→ Collectors...");
$collData=[
    ['Samuel Kiprotich','+254730201001'],
    ['Agnes Wambui','+254730201002'],
    ['Hassan Omar','+254730201003'],
    ['Beatrice Akinyi','+254730201004'],
    ['Moses Njoroge','+254730201005'],
];
$collIds=[];
foreach($collData as [$name,$phone]){
    $email=strtolower(str_replace(' ','.',explode(' ',$name)[0])).rand(10,99).'@collector.wms';
    $zid=$zoneIds[count($collIds)%count($zoneIds)]??1;
    $pdo->exec("INSERT IGNORE INTO users (tenant_id,uuid,name,email,phone,password_hash,role_id,status,email_verified_at,created_at,updated_at)
        VALUES($tid,".q($pdo,seed_uid()).",".q($pdo,$name).",".q($pdo,$email).",".q($pdo,$phone).",
        '".password_hash('Collector@1234',PASSWORD_BCRYPT)."',$collectorRoleId,'active',NOW(),NOW(),NOW())");
    $userId=(int)$pdo->query("SELECT id FROM users WHERE tenant_id=$tid AND phone=".q($pdo,$phone)." LIMIT 1")->fetchColumn();
    $zones=json_encode([$zid]);
    $pdo->exec("INSERT IGNORE INTO collectors (tenant_id,user_id,type,phone,status,zones,registered_via,created_at,updated_at)
        VALUES($tid,$userId,'individual',".q($pdo,$phone).",'active',".q($pdo,$zones).",'web',NOW(),NOW())");
    $collIds[]=(int)$pdo->query("SELECT id FROM collectors WHERE tenant_id=$tid AND phone=".q($pdo,$phone)." LIMIT 1")->fetchColumn();
}
step("✓ Collectors: ".count($collIds));

// ── Tickets ───────────────────────────────────────────────────────────────────
step("→ Tickets...");
$ticketData=[
    ['Missed Collection','My waste was not collected last Monday','open','normal','billing'],
    ['Billing Issue','I was charged twice this month','open','high','billing'],
    ['Bin Overflow','Shared bin is full','open','normal','service'],
    ['Service Request','Add second collection point','resolved','normal','service'],
    ['Payment Not Reflected','Paid but invoice unpaid','open','high','billing'],
    ['Wrong Invoice Amount','Invoice amount incorrect','open','normal','billing'],
    ['Route Change Request','Please change my collection day','pending','low','service'],
    ['Broken Bin','My bin has a cracked lid','open','normal','equipment'],
];
foreach($ticketData as $i=>[$subject,$body,$status,$priority,$cat]){
    $cid=$customerIds[$i%count($customerIds)];
    $ref='TKT-'.date('Y').'-'.str_pad((string)($i+1),4,'0',STR_PAD_LEFT);
    $pdo->exec("INSERT IGNORE INTO tickets (tenant_id,reference,customer_id,category,priority,subject,status,origin,locale,created_at,updated_at)
        VALUES($tid,".q($pdo,$ref).",$cid,".q($pdo,$cat).",".q($pdo,$priority).",".q($pdo,$subject).",".
        q($pdo,$status).",'portal','en',NOW(),NOW())");
    $ticketId=(int)$pdo->lastInsertId();
    $pdo->exec("INSERT IGNORE INTO ticket_replies (tenant_id,ticket_id,body,is_internal,created_at)
        VALUES($tid,$ticketId,".q($pdo,$body).",0,NOW())");
    if($status==='resolved'){
        $pdo->exec("INSERT IGNORE INTO ticket_replies (tenant_id,ticket_id,body,is_internal,created_at)
            VALUES($tid,$ticketId,'Issue resolved. Thank you for contacting us.',0,NOW())");
    }
}
step("✓ Tickets: ".count($ticketData));

// ── Announcements ─────────────────────────────────────────────────────────────
step("→ Announcements...");
$anns=[
    ['🗓 Christmas Collection Schedule','Collections on 25th Dec move to 26th Dec.','Service Notice',1,1],
    ['♻ New Recycling Programme','Sort waste: General, Recyclables, Organic.','Programme',1,0],
    ['📱 Pay via M-Pesa','Pay bills via M-Pesa Paybill 123456.','Billing',1,0],
    ['⚠ Route Change - Westlands','Westlands served afternoons due to road works.','Operations',1,1],
    ['🌱 Green Initiative','Our vehicles now use solar panels to reduce emissions.','Environment',1,0],
];
foreach($anns as [$title,$body,$type,$pub,$pin]){
    $pdo->exec("INSERT IGNORE INTO announcements (tenant_id,title,body,type,audience,published_at,created_by,created_at,updated_at)
        VALUES($tid,".q($pdo,$title).",".q($pdo,$body).",".q($pdo,$type).",'all',".
        ($pub?"NOW()":"NULL").",1,NOW(),NOW())");
}
step("✓ Announcements: ".count($anns));

// ── FAQs ──────────────────────────────────────────────────────────────────────
step("→ FAQs...");
$faqs=[
    ['When is my collection day?','Your collection day is on the calendar at /calendar.','General','en',0],
    ['How do I pay my invoice?','Pay via M-Pesa Paybill 123456, bank transfer, or cash.','Billing','en',1],
    ['What can I recycle?','Plastics, paper, cardboard, glass, metals. Rinse containers.','Recycling','en',2],
    ['How to report missed collection?','Use the portal, SMS 12345, or call our helpline.','Service','en',3],
    ['Can I get a larger bin?','Yes, upgrade your plan. Contact us.','Bins','en',4],
    ['How to book bulky pickup?','Submit via portal or SMS. We will quote you.','Service','en',5],
];
foreach($faqs as [$q,$a,$cat,$loc,$sort]){
    $pdo->exec("INSERT IGNORE INTO faqs (tenant_id,locale_code,question,answer,category,sort_order,is_active,created_at,updated_at)
        VALUES($tid,".q($pdo,$loc).",".q($pdo,$q).",".q($pdo,$a).",".q($pdo,$cat).",$sort,1,NOW(),NOW())");
}
step("✓ FAQs: ".count($faqs));

// ── Sorting guide ─────────────────────────────────────────────────────────────
step("→ Sorting guide...");
$sgItems=[
    ['Plastic Bottles','Rinse before recycling','["PET bottles","HDPE containers"]','Recyclables',0,0],
    ['Cardboard','Flatten boxes','["Cereal boxes","shipping boxes","corrugated cardboard"]','Paper / Cardboard',0,1],
    ['Food Waste','Green organic bin. No meat or dairy.','["Fruit peels","vegetable scraps","leftovers"]','Organic / Compost',0,2],
    ['Glass Bottles','Rinse and remove lids.','["Wine bottles","jars","drinking glasses"]','Glass',0,3],
    ['E-Waste','Call for special pickup — do NOT bin.','["Phones","laptops","TVs","monitors"]','E-Waste',1,4],
    ['Batteries','Drop at designated collection points.','["AA batteries","AAA batteries","car batteries","phone batteries"]','Hazardous',1,5],
    ['Metal Cans','Rinse and crush if possible.','["Tin cans","aluminium cans","steel tins"]','Metal / Scrap',0,6],
    ['Newspapers','Bundle and tie. Keep dry.','["Newspapers","magazines","books","catalogues"]','Paper / Cardboard',0,7],
];
foreach($sgItems as [$name,$howTo,$synonymsJson,$catName,$hazard,$sort]){
    $catId=(int)$pdo->query("SELECT id FROM waste_categories WHERE tenant_id=$tid AND name=".q($pdo,$catName)." LIMIT 1")->fetchColumn();
    $pdo->exec("INSERT IGNORE INTO sorting_guide_items (tenant_id,locale_code,waste_category_id,item_name,how_to_dispose,synonyms,is_recyclable,is_hazardous,sort_order,is_active,created_at,updated_at)
        VALUES($tid,'en',".($catId?$catId:"NULL").",".q($pdo,$name).",".q($pdo,$howTo).",".
        q($pdo,$synonymsJson).",".($hazard?0:1).",$hazard,$sort,1,NOW(),NOW())");
}
step("✓ Sorting guide: ".count($sgItems));

// ── Rewards ───────────────────────────────────────────────────────────────────
step("→ Rewards...");
$pdo->exec("INSERT IGNORE INTO reward_rules (tenant_id,name,`trigger`,points,is_active,created_at)
    VALUES($tid,'Collection Bonus','collection_completed',10,1,NOW()),
           ($tid,'Payment Bonus','invoice_paid',25,1,NOW()),
           ($tid,'Referral Bonus','referral_registered',100,1,NOW()),
           ($tid,'Dumping Report','dumping_reported',50,1,NOW())");
$pdo->exec("INSERT IGNORE INTO reward_catalogue (tenant_id,name,type,points_cost,stock,is_active,created_at)
    VALUES($tid,'1 Month Discount','discount',500,10,1,NOW()),
           ($tid,'Free Bulky Pickup','service',1000,3,1,NOW()),
           ($tid,'Priority Support','service',300,20,1,NOW()),
           ($tid,'WMS Branded Bag','physical',200,50,1,NOW())");
$ruleId=(int)$pdo->query("SELECT id FROM reward_rules WHERE tenant_id=$tid LIMIT 1")->fetchColumn();
foreach(array_slice($customerIds,0,8) as $cid){
    $pts=rand(100,600);
    $pdo->exec("INSERT IGNORE INTO reward_points (tenant_id,customer_id,rule_id,type,points,balance_after,reference_type,reference_id,notes,created_at)
        VALUES($tid,$cid,$ruleId,'credit',$pts,$pts,'manual',0,'Welcome bonus',NOW())");
}
step("✓ Rewards seeded");

// ── Permits ───────────────────────────────────────────────────────────────────
step("→ Permits...");
$permits=[
    ['NEMA Licence','NEMA/2024/WMS/001','National Environment Management Authority',date('Y-01-01'),date('Y-12-31'),'active'],
    ['County Business Permit','NBI/BP/2024/12345','Nairobi City County',date('Y-01-01'),date('Y-12-31'),'active'],
    ['Vehicle Roadworthiness','KBZ-123A/2024','NTSA',date('Y-01-01'),date('Y').'-09-30','active'],
    ['OSHA Certificate','OSHA/2024/WMS/456','DOSHS',date('Y-01-01'),date('Y-12-31'),'active'],
    ['EPR Registration','EPR/KE/2024/789','NEMA',date('Y-01-01'),date('Y',strtotime('+2 years')).'-12-31','active'],
];
foreach($permits as [$type,$num,$auth,$issued,$expiry,$status]){
    $pdo->exec("INSERT IGNORE INTO permits (tenant_id,permit_type,permit_number,issued_at,expires_at,status,notes,created_at,updated_at)
        VALUES($tid,".q($pdo,$type).",".q($pdo,$num).",".q($pdo,$issued).",".q($pdo,$expiry).",".
        q($pdo,$status).",".q($pdo,"Issued by $auth").",NOW(),NOW())");
}
step("✓ Permits: ".count($permits));

// ── Notification templates ────────────────────────────────────────────────────
step("→ Notification templates...");
$templates=[
    ['invoice.sent','sms','en','Invoice Ready','Dear :name, invoice :invoice_number for :amount due :due_date. Pay via M-Pesa 123456.'],
    ['invoice.overdue','sms','en','Invoice Overdue','Dear :name, invoice :invoice_number for :amount is OVERDUE by :days days. Pay now to avoid suspension.'],
    ['payment.received','sms','en','Payment Received','Payment of :amount received. Thank you! Ref: :provider_ref'],
    ['collection.reminder','sms','en','Collection Tomorrow','Reminder: Waste collected tomorrow. Ensure bin accessible by 6 AM.'],
    ['auth.verify_otp','sms','en','Verify Code','Your :app code: :code (10 mins). Do not share.'],
    ['auth.two_factor_otp','sms','en','Login Code','Your :app login code: :code (5 mins).'],
    ['auth.password_reset','email','en','Reset Password',"Dear :name,\n\nReset your password: :reset_url\n\nExpires in 1 hour.\n\n:app Team"],
    ['invoice.sent','email','en','Invoice Ready',"Dear :name,\n\nInvoice :invoice_number for :amount is ready. Due: :due_date\n\nLog in to pay.\n\n:app Team"],
    ['collection.reminder','email','en','Collection Reminder',"Dear :name,\n\nYour waste collection is scheduled for tomorrow. Please ensure your bin is accessible by 6:00 AM.\n\nThank you,\n:app Team"],
];
foreach($templates as [$slug,$ch,$loc,$subj,$body]){
    foreach([null,$tid] as $tenantId){
        $pdo->exec("INSERT IGNORE INTO notification_templates (tenant_id,slug,channel,locale_code,subject,body,status,created_at,updated_at)
            VALUES(".($tenantId?"$tenantId":"NULL").",".q($pdo,$slug).",".q($pdo,$ch).",".
            q($pdo,$loc).",".q($pdo,$subj).",".q($pdo,$body).",'approved',NOW(),NOW())");
    }
}
step("✓ Templates: ".count($templates));

// ── Aggregation centres ───────────────────────────────────────────────────────
step("→ Aggregation centres...");
$centres=[
    ['Dandora Aggregation Centre',null,-1.2585,36.8943,'John Mwangi','+254720300001'],
    ['Westlands Collection Hub',null,-1.2631,36.8046,'Jane Kamau','+254720300002'],
    ['Industrial Area Depot',null,-1.3072,36.8472,'Peter Omondi','+254720300003'],
];
$centreIds=[];
foreach($centres as [$name,$areaId,$lat,$lng,$contact,$phone]){
    $pdo->exec("INSERT IGNORE INTO aggregation_centres (tenant_id,name,lat,lng,contact_name,contact_phone,is_active,created_at,updated_at)
        VALUES($tid,".q($pdo,$name).",$lat,$lng,".q($pdo,$contact).",".q($pdo,$phone).",1,NOW(),NOW())");
    $centreIds[]=(int)$pdo->lastInsertId();
}
// Price lists
$recycleId=(int)$pdo->query("SELECT id FROM waste_categories WHERE tenant_id=$tid AND name LIKE '%Recycl%' LIMIT 1")->fetchColumn();
if($recycleId&&isset($centreIds[0])&&$centreIds[0]>0){
    $pdo->exec("INSERT IGNORE INTO material_price_lists (tenant_id,centre_id,waste_category_id,material_name,price_per_kg_minor,currency_code,valid_from,is_active,created_at)
        VALUES($tid,{$centreIds[0]},$recycleId,'Mixed Recyclables',5,'KES','".date('Y-m-01')."',1,NOW())");
}
step("✓ Aggregation centres: ".count($centres));

// ── Compliance templates ──────────────────────────────────────────────────────
step("→ Compliance templates...");
$compT=[
    ['Vehicle Safety Check','monthly',7,'Vehicle pre-use safety check','vehicle-safety'],
    ['Driver Medical','annual',30,'Annual driver fitness cert','driver-medical'],
    ['Bin Sanitization','weekly',2,'Weekly bin cleaning log','bin-sanitation'],
    ['NEMA Environmental Audit','annual',60,'Annual NEMA audit','nema-audit'],
    ['OSHA Workplace Safety','annual',30,'Annual OSHA compliance','osha-safety'],
];
foreach($compT as [$name,$freq,$reminder,$desc,$slug]){
    $pdo->exec("INSERT IGNORE INTO compliance_templates (tenant_id,name,slug,renewal_days,reminder_days,is_active,created_at)
        VALUES($tid,".q($pdo,$name).",".q($pdo,$slug).",".
        ($freq==='weekly'?7:($freq==='monthly'?30:365)).",$reminder,1,NOW())");
}
step("✓ Compliance templates: ".count($compT));

// ── Pickup requests ───────────────────────────────────────────────────────────
step("→ Pickup requests...");
$pickups=[
    [$customerIds[0]??1,'bulky','Old sofa and mattress for disposal','requested'],
    [$customerIds[2]??1,'e_waste','2 laptops and old TV','scheduled'],
    [$customerIds[4]??1,'garden','Large pile of grass cuttings','completed'],
    [$customerIds[6]??1,'other','Restaurant waste - special handling','requested'],
    [$customerIds[8]??1,'hazardous','Old batteries and chemicals','requested'],
];
foreach($pickups as [$cid,$type,$desc,$status]){
    $pdo->exec("INSERT IGNORE INTO pickup_requests (tenant_id,customer_id,type,description,status,origin,currency_code,created_at,updated_at)
        VALUES($tid,$cid,".q($pdo,$type).",".q($pdo,$desc).",".q($pdo,$status).",'portal','KES',NOW(),NOW())");
}
step("✓ Pickup requests: ".count($pickups));

// ── Dumping reports ───────────────────────────────────────────────────────────
step("→ Dumping reports...");
$dumps=[
    ['DUMP-'.strtoupper(bin2hex(random_bytes(3))),'Near Uhuru Park gate','Pile of construction debris','reported'],
    ['DUMP-'.strtoupper(bin2hex(random_bytes(3))),'Mathare River bank','Household waste bags by the river','investigating'],
    ['DUMP-'.strtoupper(bin2hex(random_bytes(3))),'Industrial Area road 5','Drums of liquid waste','investigating'],
];
foreach($dumps as [$ref,$landmark,$desc,$status]){
    $pdo->exec("INSERT IGNORE INTO dumping_reports (tenant_id,reference,description,landmark,status,origin,created_at,updated_at)
        VALUES($tid,".q($pdo,$ref).",".q($pdo,$desc).",".q($pdo,$landmark).",".q($pdo,$status).",'web',NOW(),NOW())");
}
step("✓ Dumping reports: ".count($dumps));

// ── Feature flags ─────────────────────────────────────────────────────────────
step("→ Feature flags...");
$flags=['iot_enabled'=>0,'epr_module'=>1,'low_data_default'=>0,'rewards_enabled'=>1,
        'ussd_enabled'=>1,'sms_enabled'=>1,'county_mode'=>0,'webpush_enabled'=>0];
foreach($flags as $flag=>$enabled){
    $pdo->exec("INSERT IGNORE INTO feature_flags (tenant_id,flag,enabled,updated_at) VALUES($tid,".q($pdo,$flag).",$enabled,NOW())
        ON DUPLICATE KEY UPDATE enabled=$enabled,updated_at=NOW()");
}
foreach(['iot_enabled'=>0,'low_data_default'=>0] as $flag=>$enabled){
    $pdo->exec("INSERT IGNORE INTO feature_flags (tenant_id,flag,enabled,updated_at) VALUES(NULL,".q($pdo,$flag).",$enabled,NOW())
        ON DUPLICATE KEY UPDATE enabled=$enabled,updated_at=NOW()");
}
step("✓ Feature flags: ".count($flags));

// ── Tenant settings ───────────────────────────────────────────────────────────
step("→ Tenant settings...");
$settings=[
    'product_name'=>'WMS','primary_color'=>'#166534',
    'sms_provider'=>'africas_talking','sms_username'=>'sandbox',
    'sms_sender_id'=>'WMS','sms_env'=>'sandbox',
    'ussd_provider'=>'africas_talking','ussd_service_code'=>'*123#',
    'mpesa_env'=>'sandbox','mpesa_shortcode'=>'123456',
    'notify_invoice_sms'=>'1','notify_invoice_email'=>'1',
    'notify_payment_sms'=>'1','notify_payment_email'=>'1',
    'notify_schedule_sms'=>'1','notify_schedule_email'=>'0',
    'notify_ticket_email'=>'1','notify_ticket_sms'=>'0',
    'dunning_enabled'=>'1','dunning_day_1'=>'7','dunning_day_2'=>'14','dunning_day_3'=>'21',
    'grace_days'=>'7','default_tax_rate'=>'16',
    'earnings_per_collection_minor'=>'200',
    'privacy_policy_html'=>'<p>Data protected under Kenya Data Protection Act 2019.</p>',
    'terms_html'=>'<p>Pay collection fees on time and ensure bin access on collection days.</p>',
    'footer_credit_visible'=>'1','kra_etims_sandbox'=>'true',
    'dumping_alert_email'=>'admin@wms.local',
];
foreach($settings as $key=>$value){
    $pdo->exec("INSERT INTO tenant_settings (tenant_id,`key`,value,updated_at) VALUES($tid,".q($pdo,$key).",".q($pdo,$value).",NOW())
        ON DUPLICATE KEY UPDATE value=".q($pdo,$value).",updated_at=NOW()");
}
$pdo->exec("UPDATE tenants SET product_name='East Africa WMS',primary_color='#166534',
    default_locale='en',currency_code='KES',invoice_prefix='INV',
    footer_credit_visible=1 WHERE id=$tid");
step("✓ Settings: ".count($settings));

// ── Audit log ─────────────────────────────────────────────────────────────────
step("→ Audit log...");
$uid=(int)$pdo->query("SELECT id FROM users WHERE tenant_id=$tid AND email='admin@wms.local' LIMIT 1")->fetchColumn();
$auditActions=[
    ['login','{"method":"email"}'],['customer_created','{"name":"Alice Mwangi"}'],
    ['invoice_sent','{"invoice_number":"INV-2024-00001"}'],['payment_recorded','{"amount_minor":50000}'],
    ['schedule_generated','{"count":5}'],['settings_changed','{"key":"product_name"}'],
];
foreach($auditActions as [$action,$notes]){
    $pdo->exec("INSERT IGNORE INTO audit_logs (tenant_id,user_id,ip_address,action,notes,created_at)
        VALUES($tid,$uid,'127.0.0.1',".q($pdo,$action).",".q($pdo,$notes).",NOW())");
}
step("✓ Audit log entries: ".count($auditActions));

// ── Final summary ─────────────────────────────────────────────────────────────
step("\n=== SUMMARY ===");
$check=['customers','subscriptions','invoices','payments','collection_tasks','waste_records',
        'tickets','collectors','announcements','faqs','permits','zones','routes','vehicles',
        'drivers','bins','aggregation_centres','sorting_guide_items','reward_rules',
        'notification_templates','disposal_facilities','pickup_requests','dumping_reports'];
foreach($check as $t){
    $n=(int)$pdo->query("SELECT COUNT(*) FROM `$t` WHERE tenant_id=$tid")->fetchColumn();
    step("  $t: $n");
}
step("\n✅ SEEDING COMPLETE!");
step("URL:      http://localhost/WMS/public/login");
step("Email:    admin@wms.local");
step("Password: Admin@1234");
step("\n⚠ DELETE this file: public/seed_demo.php");
echo "</pre>";
