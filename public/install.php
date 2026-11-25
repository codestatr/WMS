<?php

/**
 * WMS First-Run Installer
 *
 * Steps:
 *   1  — Requirements check (PHP version, extensions, file permissions)
 *   2  — Database connection (host/name/user/password test)
 *   3  — Environment writer (.env file)
 *   4  — Database migration (schema.sql)
 *   5  — Seed (roles, permissions, locales, countries, super-admin tenant + user)
 *   6  — Complete (delete install.php reminder)
 *
 * Security:
 *   • Blocks access once .env exists AND migrations table has rows
 *   • install.php should be deleted after setup
 *
 * [VERIFY] file permissions allow writing .env and running schema.sql
 */

declare(strict_types=1);

define('ROOT', dirname(__DIR__));
define('INSTALL_VERSION', '1.0.0');

// ── Block if already installed ────────────────────────────────────────────────
if (file_exists(ROOT . '/.env')) {
    // Check migrations table as secondary guard
    try {
        $lines = file(ROOT . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $env   = [];
        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
            [$k,$v] = explode('=', $line, 2);
            $env[trim($k)] = trim($v, '"\'');
        }
        $dsn = "mysql:host={$env['DB_HOST']};dbname={$env['DB_NAME']};charset=utf8mb4";
        $pdo = new PDO($dsn, $env['DB_USER'], $env['DB_PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $count = (int)$pdo->query("SELECT COUNT(*) FROM migrations")->fetchColumn();
        if ($count > 0) {
            http_response_code(404);
            die('<h2>Already installed.</h2><p>Delete <code>public/install.php</code> to remove this installer.</p>');
        }
    } catch (\Throwable) {}
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function req_check(): array
{
    $checks = [];
    $checks[] = ['PHP >= 8.2',  PHP_VERSION_ID >= 80200,            PHP_VERSION];
    $checks[] = ['PDO MySQL',   extension_loaded('pdo_mysql'),       extension_loaded('pdo_mysql')?'ok':'missing'];
    $checks[] = ['mbstring',    extension_loaded('mbstring'),        extension_loaded('mbstring')?'ok':'missing'];
    $checks[] = ['openssl',     extension_loaded('openssl'),         extension_loaded('openssl')?'ok':'missing'];
    $checks[] = ['sodium',      extension_loaded('sodium'),          extension_loaded('sodium')?'ok':'missing'];
    $checks[] = ['json',        extension_loaded('json'),            extension_loaded('json')?'ok':'missing'];
    $checks[] = ['.env writable', is_writable(ROOT) || file_exists(ROOT.'/.env'), is_writable(ROOT)?'ok':'check permissions'];
    $checks[] = ['storage/ writable', is_dir(ROOT.'/storage') && is_writable(ROOT.'/storage'), is_writable(ROOT.'/storage')?'ok':'check permissions'];
    return $checks;
}

function test_db(string $host, string $name, string $user, string $pass, string $port = '3306'): array
{
    try {
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $ver = $pdo->query('SELECT VERSION()')->fetchColumn();
        return ['ok' => true, 'version' => $ver, 'pdo' => $pdo];
    } catch (\Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function run_schema(PDO $pdo, string $schemaPath): array
{
    if (!file_exists($schemaPath)) return ['ok'=>false,'error'=>'schema.sql not found at '.$schemaPath];
    $sql = file_get_contents($schemaPath);
    // Split on semicolons (simple approach; works for well-formed DDL)
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    $run = 0; $errors = [];
    foreach ($statements as $stmt) {
        if (!$stmt) continue;
        try { $pdo->exec($stmt); $run++; }
        catch (\Throwable $e) {
            // Skip "table already exists" errors
            if (str_contains($e->getMessage(), 'already exists')) { $run++; continue; }
            $errors[] = mb_substr($e->getMessage(),0,200) . ' [SQL: '.mb_substr($stmt,0,60).']';
        }
    }
    return ['ok' => empty($errors), 'run' => $run, 'errors' => $errors];
}

function seed_base(PDO $pdo, string $adminName, string $adminEmail, string $adminPass, string $tenantName, string $country): array
{
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS=0");

        // Tenant
        $tenantUuid = bin2hex(random_bytes(8)).'-'.bin2hex(random_bytes(4)).'-4'.substr(bin2hex(random_bytes(2)),0,3).'-'.bin2hex(random_bytes(2)).'-'.bin2hex(random_bytes(6));
        $pdo->prepare("INSERT IGNORE INTO tenants (uuid,name,slug,type,country,status,plan,created_at,updated_at) VALUES (?,?,?,?,?,'active','standard',NOW(),NOW())")
            ->execute([$tenantUuid, $tenantName, strtolower(preg_replace('/[^a-z0-9]+/i','-',$tenantName)), 'operator', strtoupper($country)]);
        $tenantId = (int)$pdo->lastInsertId();
        if (!$tenantId) {
            $tenantId = (int)$pdo->query("SELECT id FROM tenants WHERE slug='".strtolower(preg_replace('/[^a-z0-9]+/i','-',$tenantName))."' LIMIT 1")->fetchColumn();
        }

        // Role: super_admin
        $pdo->prepare("INSERT IGNORE INTO roles (tenant_id,name,slug,is_system,created_at) VALUES (?,?,?,1,NOW())")
            ->execute([$tenantId, 'Super Admin', 'super_admin']);
        $roleId = (int)$pdo->query("SELECT id FROM roles WHERE tenant_id={$tenantId} AND slug='super_admin' LIMIT 1")->fetchColumn();

        // User
        $hash = password_hash($adminPass, PASSWORD_BCRYPT, ['cost' => 12]);
        $uuid = bin2hex(random_bytes(8)).'-'.bin2hex(random_bytes(4)).'-4'.substr(bin2hex(random_bytes(2)),0,3).'-'.bin2hex(random_bytes(2)).'-'.bin2hex(random_bytes(6));
        $pdo->prepare("INSERT IGNORE INTO users (tenant_id,uuid,name,email,password_hash,role_id,status,email_verified_at,created_at,updated_at) VALUES (?,?,?,?,?,?,'active',NOW(),NOW(),NOW())")
            ->execute([$tenantId, $uuid, $adminName, $adminEmail, $hash, $roleId]);

        // Migration record
        $pdo->exec("INSERT IGNORE INTO migrations (migration,batch,run_at) VALUES ('0001_create_schema',1,NOW())");

        $pdo->exec("SET FOREIGN_KEY_CHECKS=1");
        return ['ok' => true, 'tenant_id' => $tenantId];
    } catch (\Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function write_env(array $data): bool
{
    $lines = [];
    $lines[] = "# WMS Environment Configuration — generated by installer";
    $lines[] = "# Generated: " . date('Y-m-d H:i:s');
    $lines[] = "";
    // Lock the web installer after setup so the front controller can serve WMS.
    $lines[] = "INSTALLER_LOCKED=true";
    $lines[] = "APP_ENV={$data['app_env']}";
    $lines[] = "APP_URL={$data['app_url']}";
    $lines[] = "APP_KEY={$data['app_key']}";
    $lines[] = "SECRETS_KEY={$data['secrets_key']}";
    $lines[] = "";
    $lines[] = "DB_HOST={$data['db_host']}";
    $lines[] = "DB_PORT={$data['db_port']}";
    $lines[] = "DB_NAME={$data['db_name']}";
    $lines[] = "DB_USER={$data['db_user']}";
    $lines[] = "DB_PASS={$data['db_pass']}";
    $lines[] = "";
    $lines[] = "# Add SMTP, SMS, M-Pesa credentials via Settings → Integrations in the admin panel";
    $lines[] = "CRON_SECRET=" . bin2hex(random_bytes(16));
    $lines[] = "";
    $lines[] = "LOG_LEVEL=info";
    $lines[] = "LOG_CHANNEL=file";

    return (bool)file_put_contents(ROOT . '/.env', implode("\n", $lines) . "\n");
}

// ── Step routing ──────────────────────────────────────────────────────────────
$step    = max(1, min(6, (int)($_GET['step'] ?? 1)));
$message = '';
$success = false;
$pdo     = null;

// Start the session before processing POST actions so installer progress is saved.
session_start();

// Process POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'test_db') {
        $result = test_db($_POST['db_host']??'127.0.0.1', $_POST['db_name']??'', $_POST['db_user']??'', $_POST['db_pass']??'', $_POST['db_port']??'3306');
        if ($result['ok']) {
            $_SESSION['install_db'] = $_POST;
            $_SESSION['install_db_ok'] = true;
            $message = 'Connection successful! MySQL ' . $result['version'];
            $success = true;
        } else {
            $message = 'Connection failed: ' . $result['error'];
        }
    }

    if ($action === 'write_env') {
        $db = $_SESSION['install_db'] ?? [];
        $envData = [
            'app_env'     => 'production',
            'app_url'     => rtrim($_POST['app_url']??'http://localhost','/'),
            'app_key'     => 'base64:'.base64_encode(random_bytes(32)),
            'secrets_key' => bin2hex(random_bytes(32)),
            'db_host'     => $db['db_host'] ?? '127.0.0.1',
            'db_port'     => $db['db_port'] ?? '3306',
            'db_name'     => $db['db_name'] ?? '',
            'db_user'     => $db['db_user'] ?? '',
            'db_pass'     => $db['db_pass'] ?? '',
        ];
        if (write_env($envData)) {
            $success = true; $message = '.env file written successfully.';
            $step = 4;
        } else {
            $message = 'Failed to write .env — check directory permissions.';
        }
    }

    if ($action === 'migrate') {
        $db = $_SESSION['install_db'] ?? [];
        $r  = test_db($db['db_host']??'127.0.0.1', $db['db_name']??'', $db['db_user']??'', $db['db_pass']??'', $db['db_port']??'3306');
        if ($r['ok']) {
            $result = run_schema($r['pdo'], ROOT . '/database/schema.sql');
            if ($result['ok']) {
                $success = true;
                $message = "Schema applied: {$result['run']} statements executed.";
                $_SESSION['install_migrate_ok'] = true;
                $step = 5;
            } else {
                $message = 'Schema errors: ' . implode('; ', array_slice($result['errors'], 0, 3));
            }
        } else {
            $message = 'DB connection lost: ' . $r['error'];
        }
    }

    if ($action === 'seed') {
        $db = $_SESSION['install_db'] ?? [];
        $r  = test_db($db['db_host']??'127.0.0.1', $db['db_name']??'', $db['db_user']??'', $db['db_pass']??'', $db['db_port']??'3306');
        if ($r['ok']) {
            $result = seed_base(
                $r['pdo'],
                $_POST['admin_name']   ?? 'Admin',
                $_POST['admin_email']  ?? 'admin@example.com',
                $_POST['admin_pass']   ?? '',
                $_POST['tenant_name']  ?? 'My Organisation',
                $_POST['country']      ?? 'KE'
            );
            if ($result['ok']) {
                $success = true;
                $message = "Seeded! Tenant #{$result['tenant_id']} created. You can now log in.";
                $_SESSION['install_done'] = true;
                $step = 6;
            } else {
                $message = 'Seed error: ' . $result['error'];
            }
        } else {
            $message = 'DB connection lost: ' . $r['error'];
        }
    }
}

// Determine step from session progress
if (!isset($_GET['step'])) {
    if (!empty($_SESSION['install_done']))       $step = 6;
    elseif (!empty($_SESSION['install_migrate_ok'])) $step = 5;
    elseif (file_exists(ROOT.'/.env'))           $step = 4;
    elseif (!empty($_SESSION['install_db_ok']))  $step = 3;
    else                                          $step = 1;
}

$checks   = req_check();
$allOk    = array_product(array_column($checks, 1));

?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>WMS Installer v<?= INSTALL_VERSION ?></title>
  <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:system-ui,sans-serif;background:#f4f4f4;color:#222;min-height:100vh;display:flex;align-items:center;justify-content:center}
    .wrap{background:#fff;border-radius:8px;box-shadow:0 2px 16px rgba(0,0,0,.12);max-width:640px;width:100%;padding:32px;margin:24px}
    h1{font-size:1.5rem;color:#1a5c3a;margin-bottom:4px}
    .subtitle{color:#666;font-size:.9rem;margin-bottom:24px}
    .steps{display:flex;gap:4px;margin-bottom:24px;flex-wrap:wrap}
    .step{padding:4px 12px;border-radius:20px;font-size:.8rem;background:#eee;color:#666}
    .step.done{background:#d4edda;color:#1a5c3a}
    .step.active{background:#1a5c3a;color:#fff;font-weight:600}
    label{display:block;font-size:.85rem;font-weight:600;margin:12px 0 4px}
    input,select{width:100%;padding:8px 10px;border:1px solid #ccc;border-radius:4px;font-size:.9rem}
    .grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    button{background:#1a5c3a;color:#fff;border:none;padding:10px 24px;border-radius:4px;font-size:.95rem;cursor:pointer;margin-top:16px}
    button:hover{background:#145230}
    .msg{padding:10px 14px;border-radius:4px;margin:12px 0;font-size:.9rem}
    .msg.ok{background:#d4edda;color:#1a5c3a;border:1px solid #a8d5b4}
    .msg.err{background:#f8d7da;color:#842029;border:1px solid #f1aeb5}
    .check-row{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #eee;font-size:.9rem}
    .check-ok{color:green;font-weight:600}
    .check-fail{color:red;font-weight:600}
    .note{font-size:.8rem;color:#888;margin-top:8px}
    a{color:#1a5c3a}
    .big-ok{text-align:center;padding:32px 0}
    .big-ok .icon{font-size:4rem}
    .big-ok h2{color:#1a5c3a;margin:8px 0}
  </style>
</head>
<body>
<div class="wrap">
  <h1>🌱 WMS Installer</h1>
  <p class="subtitle">East Africa Waste Management System v<?= INSTALL_VERSION ?></p>

  <!-- Step indicators -->
  <div class="steps">
    <?php foreach (['Requirements','Database','Environment','.env → Schema','Seed Admin','Complete'] as $i => $lbl): ?>
      <div class="step <?= ($i+1 < $step)?'done':(($i+1===$step)?'active':'') ?>"><?= $i+1 ?>. <?= $lbl ?></div>
    <?php endforeach; ?>
  </div>

  <?php if ($message): ?>
    <div class="msg <?= $success?'ok':'err' ?>"><?= h($message) ?></div>
  <?php endif; ?>

  <!-- ── Step 1: Requirements ───────────────────────────────────────────── -->
  <?php if ($step === 1): ?>
    <h2>System Requirements</h2>
    <?php foreach ($checks as [$label, $ok, $detail]): ?>
      <div class="check-row">
        <span><?= h($label) ?></span>
        <span class="<?= $ok?'check-ok':'check-fail' ?>"><?= $ok?'✓':'✗' ?> <?= h((string)$detail) ?></span>
      </div>
    <?php endforeach; ?>
    <?php if ($allOk): ?>
      <p class="msg ok">All requirements met.</p>
      <a href="?step=2"><button type="button">Next: Database →</button></a>
    <?php else: ?>
      <p class="msg err">Fix failing requirements before continuing.</p>
    <?php endif; ?>

  <!-- ── Step 2: Database ───────────────────────────────────────────────── -->
  <?php elseif ($step === 2): ?>
    <h2>Database Connection</h2>
    <form method="POST">
      <input type="hidden" name="action" value="test_db">
      <div class="grid2">
        <div><label>Host</label><input name="db_host" value="<?= h($_SESSION['install_db']['db_host']??'127.0.0.1') ?>" required></div>
        <div><label>Port</label><input name="db_port" value="<?= h($_SESSION['install_db']['db_port']??'3306') ?>"></div>
      </div>
      <label>Database Name</label><input name="db_name" value="<?= h($_SESSION['install_db']['db_name']??'wms') ?>" required>
      <label>Username</label><input name="db_user" value="<?= h($_SESSION['install_db']['db_user']??'root') ?>" required>
      <label>Password</label><input type="password" name="db_pass" value="">
      <p class="note">The database must already exist. The installer will create tables but not the database itself.</p>
      <button>Test Connection</button>
    </form>
    <?php if (!empty($_SESSION['install_db_ok'])): ?>
      <a href="?step=3"><button type="button" style="background:#555">Next: Environment →</button></a>
    <?php endif; ?>

  <!-- ── Step 3: Environment ───────────────────────────────────────────── -->
  <?php elseif ($step === 3): ?>
    <h2>Application Environment</h2>
    <?php if (file_exists(ROOT.'/.env')): ?>
      <p class="msg ok">.env already exists — skip to next step if correct.</p>
      <a href="?step=4"><button type="button">Skip (use existing .env) →</button></a>
    <?php endif; ?>
    <form method="POST">
      <input type="hidden" name="action" value="write_env">
      <label>Application URL (no trailing slash)</label>
      <input name="app_url" value="http://localhost" required placeholder="https://wms.yourdomain.com">
      <p class="note">APP_KEY and SECRETS_KEY will be auto-generated. DB credentials carried from step 2.</p>
      <button>Write .env File</button>
    </form>

  <!-- ── Step 4: Schema ────────────────────────────────────────────────── -->
  <?php elseif ($step === 4): ?>
    <h2>Database Schema</h2>
    <p style="font-size:.9rem;margin-bottom:12px">This will run <code>database/schema.sql</code> against your database. Existing tables will be preserved (<code>IF NOT EXISTS</code>).</p>
    <form method="POST">
      <input type="hidden" name="action" value="migrate">
      <button>Run Schema Migration</button>
    </form>
    <?php if (!empty($_SESSION['install_migrate_ok'])): ?>
      <a href="?step=5"><button type="button" style="background:#555;margin-left:8px">Next: Seed Admin →</button></a>
    <?php endif; ?>

  <!-- ── Step 5: Seed ───────────────────────────────────────────────────── -->
  <?php elseif ($step === 5): ?>
    <h2>Create Admin Account</h2>
    <form method="POST">
      <input type="hidden" name="action" value="seed">
      <label>Organisation Name</label><input name="tenant_name" value="My WMS Organisation" required>
      <div class="grid2">
        <div><label>Country (ISO2)</label>
          <select name="country">
            <?php foreach (['KE'=>'Kenya','UG'=>'Uganda','TZ'=>'Tanzania','RW'=>'Rwanda','ET'=>'Ethiopia','GH'=>'Ghana','NG'=>'Nigeria'] as $k=>$v): ?>
              <option value="<?= $k ?>"><?= $v ?> (<?= $k ?>)</option>
            <?php endforeach; ?>
          </select></div>
        <div><label>Admin Name</label><input name="admin_name" value="Admin" required></div>
      </div>
      <label>Admin Email</label><input type="email" name="admin_email" required>
      <label>Admin Password (min 10 chars)</label>
      <input type="password" name="admin_pass" minlength="10" required autocomplete="new-password">
      <p class="note">[VERIFY] you can reset this password from the login screen later.</p>
      <button>Create Admin &amp; Complete Setup</button>
    </form>

  <!-- ── Step 6: Done ───────────────────────────────────────────────────── -->
  <?php elseif ($step === 6): ?>
    <div class="big-ok">
      <div class="icon">🎉</div>
      <h2>Installation Complete</h2>
      <p style="color:#555;margin:8px 0 16px">Your WMS instance is ready.</p>
      <a href="/login"><button type="button">Go to Login →</button></a>
    </div>
    <p class="note" style="text-align:center;margin-top:16px">
      ⚠️ <strong>Security:</strong> Delete <code>public/install.php</code> immediately after logging in.<br>
      Next: configure SMS, M-Pesa, and SMTP in Settings → Integrations.
    </p>
  <?php endif; ?>
</div>
</body>
</html>
