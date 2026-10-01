<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Quick diagnostic — shows PHP version, loaded extensions, DB connection, autoload.
 * DELETE after debugging.
 */
ini_set('display_errors', '1');
error_reporting(E_ALL);

echo "<pre style='font-family:monospace;font-size:13px;background:#1a1a1a;color:#0f0;padding:20px'>";
echo "PHP VERSION: " . PHP_VERSION . "\n";
echo "SAPI: " . PHP_SAPI . "\n\n";

// Check autoload
$autoload = dirname(__DIR__) . '/vendor/autoload.php';
echo "vendor/autoload.php: " . (file_exists($autoload) ? "EXISTS" : "MISSING") . "\n";

// Check .env
$envFile = dirname(__DIR__) . '/.env';
echo ".env: " . (file_exists($envFile) ? "EXISTS" : "MISSING") . "\n\n";

// Load .env
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k,$v] = explode('=', $line, 2);
        $_ENV[trim($k)] = trim($v, '"\'');
    }
}

echo "APP_ENV: " . ($_ENV['APP_ENV'] ?? 'NOT SET') . "\n";
echo "DB_HOST: " . ($_ENV['DB_HOST'] ?? 'NOT SET') . "\n";
echo "DB_NAME: " . ($_ENV['DB_NAME'] ?? 'NOT SET') . "\n\n";

// DB test
try {
    $pdo = new PDO(
        "mysql:host=" . ($_ENV['DB_HOST'] ?? '127.0.0.1') . ";port=" . ($_ENV['DB_PORT'] ?? '3306') . ";dbname=" . ($_ENV['DB_NAME'] ?? 'wms') . ";charset=utf8mb4",
        $_ENV['DB_USER'] ?? 'root', $_ENV['DB_PASS'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    echo "DB CONNECTION: OK (" . $pdo->query('SELECT VERSION()')->fetchColumn() . ")\n";
    echo "TENANTS: " . $pdo->query("SELECT COUNT(*) FROM tenants")->fetchColumn() . "\n";
    echo "USERS:   " . $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() . "\n\n";
} catch (Throwable $e) {
    echo "DB ERROR: " . $e->getMessage() . "\n\n";
}

// Bootstrap test
echo "=== BOOTSTRAP TEST ===\n";
try {
    require $autoload;
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    echo "Application: OK\n";
    echo "installer_locked: " . ($app->config('app.installer_locked') ? 'true' : 'false') . "\n";
    
    $db = $app->make(\App\Core\Database::class);
    echo "Database singleton: OK\n";
    
    $tenant = $db->selectOne("SELECT id, name, status FROM tenants LIMIT 1");
    echo "First tenant: " . ($tenant ? "#{$tenant['id']} {$tenant['name']} ({$tenant['status']})" : "NONE") . "\n";
    
} catch (Throwable $e) {
    echo "BOOTSTRAP ERROR: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
}

echo "\n=== DONE ===\n";
echo "</pre>";
