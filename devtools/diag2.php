<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
ini_set('display_errors', '1');
error_reporting(E_ALL);
echo "<pre style='font-family:monospace;font-size:13px;background:#1a1a1a;color:#0f0;padding:20px'>";

require dirname(__DIR__) . '/vendor/autoload.php';

// Load .env
foreach (file(dirname(__DIR__).'/.env', FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line) {
    if (str_starts_with(trim($line),'#') || !str_contains($line,'=')) continue;
    [$k,$v] = explode('=', $line, 2);
    $_ENV[trim($k)] = trim($v,'"\'');
}

$app = require dirname(__DIR__) . '/bootstrap/app.php';

// Simulate a request to /login
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/WMS/public/login';
$_SERVER['SCRIPT_NAME']    = '/WMS/public/index.php';
$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['HTTPS']          = '';

echo "=== Testing route resolution ===\n";

try {
    // Test: does the TenantResolver work?
    echo "Testing TenantResolver...\n";
    $db = $app->make(\App\Core\Database::class);
    $tenant = $db->selectOne("SELECT * FROM tenants WHERE status='active' AND deleted_at IS NULL LIMIT 1");
    echo "Tenant found: " . ($tenant ? $tenant['name'] : 'NONE') . "\n\n";

    // Test: full view render of login
    echo "Testing view render...\n";
    try {
        // Init session (needed for csrf_token)
        \App\Core\Session::start($app->config('app.session', []));
        echo "Session started: OK\n";
        
        // Init translator
        $db = $app->make(\App\Core\Database::class);
        $tenant = $db->selectOne("SELECT * FROM tenants WHERE status='active' LIMIT 1");
        $scope = new \App\Core\TenantScope($tenant);
        $translator = new \App\Core\Translator($app->path('lang'), 'en', $db);
        echo "Translator: OK\n";
        
        // Test te() call
        $result = te('auth.login.title');
        echo "te('auth.login.title') = '" . $result . "'\n";
        
        // Test csrf_field()
        $csrf = csrf_field();
        echo "csrf_field(): OK (len=" . strlen($csrf) . ")\n";
        
        // Test asset()
        $assetUrl = asset('css/app.min.css');
        echo "asset(): $assetUrl\n";
        
        // Check public/assets exists
        echo "public/assets/css exists: " . (is_dir(dirname(__DIR__).'/public/assets/css') ? 'YES' : 'NO') . "\n";
        echo "public/assets/css/app.min.css: " . (file_exists(dirname(__DIR__).'/public/assets/css/app.min.css') ? 'YES' : 'MISSING (expected for dev)') . "\n";
        
    } catch (\Throwable $viewErr) {
        echo "VIEW ERROR: " . $viewErr->getMessage() . "\n";
        echo "File: " . $viewErr->getFile() . ":" . $viewErr->getLine() . "\n";
    }
    ob_start();
    $req = new \App\Core\Request();
    $res = new \App\Core\Response($app);

    // Check if helpers exist
    echo "Checking helper functions:\n";
    foreach (['e','t','te','csrf_field','format_money','base_path','asset'] as $fn) {
        echo "  $fn(): " . (function_exists($fn) ? 'OK' : 'MISSING') . "\n";
    }

    // Check config files
    echo "\nChecking config files:\n";
    foreach (['app','database','session'] as $cfg) {
        $path = dirname(__DIR__)."/config/{$cfg}.php";
        echo "  config/{$cfg}.php: " . (file_exists($path) ? 'OK' : 'MISSING') . "\n";
        if (file_exists($path)) {
            try {
                $data = require $path;
                echo "    → loaded OK (" . count($data) . " keys)\n";
            } catch (\Throwable $e2) {
                echo "    → ERROR: " . $e2->getMessage() . "\n";
            }
        }
    }

    // Check view files
    echo "\nChecking view files:\n";
    $viewPaths = [
        'layouts/app.php',
        'auth/login.php',
        'errors/500.php',
        'errors/404.php',
    ];
    foreach ($viewPaths as $vp) {
        $full = dirname(__DIR__)."/app/Views/{$vp}";
        echo "  {$vp}: " . (file_exists($full) ? 'OK' : 'MISSING') . "\n";
    }

    // Check Session class
    echo "\nTesting Session::start()...\n";
    \App\Core\Session::start([]);
    echo "Session: OK\n";

    ob_end_clean();

} catch (\Throwable $e) {
    ob_end_clean();
    echo "\n=== ERROR ===\n";
    echo "Message: " . $e->getMessage() . "\n";
    echo "File:    " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
}

echo "\n=== DONE ===\n</pre>";
