<?php

declare(strict_types=1);

/**
 * Create up to 10 clearly marked demo customers, locations, and collection tasks.
 * Usage: php bin/seed-demo-tasks.php "My WMS Organisation" 10
 */

require dirname(__DIR__) . '/bootstrap/app.php';

use App\Core\Database;

$args = array_slice($argv, 1);
if (in_array('--help', $args, true) || count($args) < 2) {
    echo "Usage: php bin/seed-demo-tasks.php <tenant-id-or-name> <count 1-10>\n";
    echo "Example: php bin/seed-demo-tasks.php \"My WMS Organisation\" 10\n";
    exit(count($args) < 2 ? 2 : 0);
}

$tenantKey = trim((string)$args[0]);
$target = filter_var($args[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
if ($tenantKey === '' || $target === false) {
    fwrite(STDERR, "Tenant is required and count must be from 1 to 10.\n");
    exit(2);
}

$db = Database::getInstance();
$numericId = ctype_digit($tenantKey) ? (int)$tenantKey : 0;
$tenants = $db->select(
    'SELECT id, name FROM tenants WHERE id=? OR name=? OR product_name=? ORDER BY id LIMIT 2',
    [$numericId, $tenantKey, $tenantKey]
);
if (count($tenants) !== 1) {
    fwrite(STDERR, count($tenants) === 0
        ? "Tenant not found. Use its exact name or ID.\n"
        : "Tenant name is ambiguous. Run this command with the tenant ID instead.\n");
    exit(1);
}
$tenantId = (int)$tenants[0]['id'];

$existing = (int)$db->scalar(
    "SELECT COUNT(*) FROM collection_tasks WHERE tenant_id=? AND notes LIKE 'DEMO DATA: CLI sample task %'",
    [$tenantId]
);
$remaining = max(0, (int)$target - $existing);
if ($remaining === 0) {
    echo "Tenant {$tenantId} already has {$existing} CLI demo tasks; no rows added.\n";
    exit(0);
}

$driver = $db->selectOne(
    "SELECT d.id FROM drivers d JOIN users u ON u.id=d.user_id
     WHERE d.tenant_id=? AND d.status='active' AND d.deleted_at IS NULL
       AND u.status='active' AND u.deleted_at IS NULL
     ORDER BY d.id LIMIT 1",
    [$tenantId]
);
$driverId = $driver ? (int)$driver['id'] : null;

// A reserved-looking invalid prefix prevents these test contacts being dialed.
$phoneStart = 0;
while ($phoneStart < 1000 && (int)$db->scalar(
    'SELECT COUNT(*) FROM customers WHERE tenant_id=? AND phone=?',
    [$tenantId, sprintf('+254000%06d', $phoneStart)]
) > 0) {
    $phoneStart++;
}
if ($phoneStart >= 1000) {
    fwrite(STDERR, "Could not reserve fake demo phone numbers. No demo rows added.\n");
    exit(1);
}

$created = [];
try {
    $db->transaction(function (Database $db) use ($tenantId, $remaining, $existing, $phoneStart, $driverId, &$created): void {
        for ($i = 1; $i <= $remaining; $i++) {
            $sequence = $existing + $i;
            $name = sprintf('DEMO - Sample customer %02d', $sequence);
            $phone = sprintf('+254000%06d', $phoneStart + $i - 1);
            $uuidHex = bin2hex(random_bytes(16));
            $uuid = sprintf('%s-%s-%s-%s-%s', substr($uuidHex, 0, 8), substr($uuidHex, 8, 4),
                substr($uuidHex, 12, 4), substr($uuidHex, 16, 4), substr($uuidHex, 20, 12));

            $customerId = $db->insert(
                "INSERT INTO customers
                    (tenant_id, uuid, type, name, phone, status, language, registered_via, source, notes, created_at, updated_at)
                 VALUES (?, ?, 'household', ?, ?, 'active', 'en', 'import', 'manual', ?, NOW(), NOW())",
                [$tenantId, $uuid, $name, $phone, 'DEMO DATA ONLY - safe to delete after testing.']
            );
            $locationId = $db->insert(
                "INSERT INTO service_locations
                    (tenant_id, customer_id, label, notes, is_primary, created_at, updated_at)
                 VALUES (?, ?, ?, ?, 1, NOW(), NOW())",
                [$tenantId, $customerId, 'Demo pickup ' . sprintf('%02d', $sequence), 'DEMO DATA ONLY - sample collection point.']
            );
            $taskId = $db->insert(
                "INSERT INTO collection_tasks
                    (tenant_id, service_location_id, driver_id, status, source, notes, created_at, updated_at)
                 VALUES (?, ?, ?, 'pending', 'manual', ?, NOW(), NOW())",
                [$tenantId, $locationId, $driverId, 'DEMO DATA: CLI sample task ' . sprintf('%02d', $sequence)]
            );
            $created[] = ['task' => $taskId, 'customer' => $customerId];
        }
    });
} catch (Throwable $e) {
    fwrite(STDERR, 'Demo data was not created: ' . $e->getMessage() . "\n");
    exit(1);
}

echo sprintf("Created %d demo collection task(s) for tenant %d.\n", count($created), $tenantId);
echo $driverId === null
    ? "Tasks are unassigned; choose an active driver under Collection Tasks > Assign.\n"
    : "Tasks are assigned to active driver ID {$driverId}; you can reassign them under Collection Tasks.\n";
echo "Each task is marked DEMO DATA. In Collection Tasks, clear the date filter with Cancel to see these rows.\n";
foreach ($created as $row) {
    echo sprintf("  Task #%d — demo customer #%d\n", $row['task'], $row['customer']);
}
