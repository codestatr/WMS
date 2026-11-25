$ErrorActionPreference = 'Stop'
$root = 'C:\wamp64\www\WMS'
Set-Location -LiteralPath $root

function Replace-Required([string]$Text, [string]$Old, [string]$New, [string]$Label) {
    if ($Text.Contains($New)) { return $Text }
    if (-not $Text.Contains($Old)) { throw "Could not locate $Label; no project files were written." }
    return $Text.Replace($Old, $New)
}

function Replace-RegexRequired([string]$Text, [string]$Pattern, [string]$Replacement, [string]$Label) {
    if ($Text -match $Pattern -and $Text -match 'tenant_theme_mode') { return $Text }
    $updated = [regex]::Replace($Text, $Pattern, $Replacement, [Text.RegularExpressions.RegexOptions]::Singleline)
    if ($updated -eq $Text) { throw "Could not locate $Label; no project files were written." }
    return $updated
}

$paths = @(
    'app\Helpers\functions.php',
    'app\Controllers\Admin\SettingsController.php',
    'routes\web.php',
    'app\Views\layouts\app.php',
    'app\Views\layouts\portal.php',
    'app\Views\layouts\driver.php',
    'app\Views\layouts\partials\topbar.php',
    'public\js\app.js'
)
foreach ($path in $paths) {
    if (-not (Test-Path -LiteralPath $path)) { throw "Required file not found: $path" }
    Copy-Item -LiteralPath $path -Destination ($path + '.before-global-theme.bak') -Force
}

$files = @{}
foreach ($path in $paths) { $files[$path] = [IO.File]::ReadAllText((Join-Path $root $path)) }

$helperPath = 'app\Helpers\functions.php'
$helper = $files[$helperPath]
if ($helper -notmatch 'function tenant_theme_mode\(') {
    $anchor = '/** Pick a readable theme foreground for a PDF or metadata color value. */'
    $helperFn = @'
/** Return the tenant-wide appearance preference shared by all portals and users. */
function tenant_theme_mode(mixed $tenant = null): string
{
    static $modes = [];
    $tenantId = $tenant instanceof \App\Core\TenantScope
        ? $tenant->id()
        : (is_array($tenant) ? (int)($tenant['id'] ?? 0)
            : (is_object($tenant) && method_exists($tenant, 'get') ? (int)$tenant->get('id', 0) : 0));
    if ($tenantId < 1) return 'light';
    if (isset($modes[$tenantId])) return $modes[$tenantId];

    try {
        $value = \App\Core\Database::getInstance()->scalar(
            "SELECT `value` FROM tenant_settings WHERE tenant_id=? AND `key`='theme_mode' LIMIT 1",
            [$tenantId]
        );
        $modes[$tenantId] = in_array($value, ['light', 'dark'], true) ? $value : 'light';
    } catch (\Throwable) {
        $modes[$tenantId] = 'light';
    }
    return $modes[$tenantId];
}

'@
    if (-not $helper.Contains($anchor)) { throw 'Could not locate theme helper insertion point; no project files were written.' }
    $helper = $helper.Replace($anchor, $helperFn + $anchor)
}
$helper = Replace-Required $helper "return '<style>:root{--brand-800:'" "return '<style>:root,:root[data-theme=`"dark`"],:root:not([data-theme=`"light`"]){--brand-800:'" 'tenant brand CSS declaration'
$files[$helperPath] = $helper

$settingsPath = 'app\Controllers\Admin\SettingsController.php'
$settings = $files[$settingsPath]
if ($settings -notmatch 'function updateTheme\(') {
    $anchor = '    public function uploadLogo(Request $request, Response $response): Response'
    $method = @'
    public function updateTheme(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.manage');
        $theme = (string)$request->input('theme', '');
        if (!in_array($theme, ['light', 'dark'], true)) {
            return $response->status(422)->json(['error' => 'Choose light or dark mode.']);
        }
        Database::getInstance()->statement(
            "INSERT INTO tenant_settings (tenant_id, `key`, `value`, updated_at)
             VALUES (?, 'theme_mode', ?, NOW())
             ON DUPLICATE KEY UPDATE value=VALUES(value), updated_at=NOW()",
            [(int)$request->get('tenant')->id(), $theme]
        );
        return $response->json(['ok' => true, 'theme' => $theme]);
    }

'@
    if (-not $settings.Contains($anchor)) { throw 'Could not locate settings controller insertion point; no project files were written.' }
    $settings = $settings.Replace($anchor, $method + $anchor)
}
$files[$settingsPath] = $settings

$routesPath = 'routes\web.php'
$routes = $files[$routesPath]
if ($routes -notmatch "'/settings/theme'") {
    $anchor = "    `$r->post('/settings',                  'Admin\SettingsController@save');"
    if (-not $routes.Contains($anchor)) { throw 'Could not locate settings route insertion point; no project files were written.' }
    $routes = $routes.Replace($anchor, $anchor + "`r`n    `$r->post('/settings/theme',            'Admin\SettingsController@updateTheme');")
}
$files[$routesPath] = $routes

$appPath = 'app\Views\layouts\app.php'
$app = $files[$appPath]
if ($app -notmatch '\$themeMode\s*=\s*tenant_theme_mode') {
    $app = Replace-Required $app '$csrfToken = csrf_token();' ('$csrfToken = csrf_token();' + "`r`n`$themeMode = tenant_theme_mode(`$tenant ?? null);") 'admin theme variable'
}
$app = Replace-Required $app 'data-theme=""' 'data-theme="<?= e($themeMode) ?>"' 'admin theme attribute'
$appPattern = 'var saved = localStorage\.getItem\(''wms_theme''\);\s*var theme = saved === ''dark'' \|\| saved === ''light''\s*\? saved\s*: \(window\.matchMedia.*?\);'
$app = [regex]::Replace($app, $appPattern, 'var theme = <?= json_encode($themeMode) ?>;', [Text.RegularExpressions.RegexOptions]::Singleline)
if ($app -match 'localStorage\.getItem\(''wms_theme''\)') { throw 'Could not replace admin browser theme lookup; no project files were written.' }
$app = $app.Replace("document.documentElement.setAttribute('data-theme', 'light');", "document.documentElement.setAttribute('data-theme', <?= json_encode(`$themeMode) ?>);")
$files[$appPath] = $app

$portalPath = 'app\Views\layouts\portal.php'
$portal = $files[$portalPath]
$portal = Replace-Required $portal 'data-theme=""' 'data-theme="<?= e(tenant_theme_mode($tenant ?? null)) ?>"' 'customer portal theme attribute'
$portalPattern = 'var saved = localStorage\.getItem\(''wms_theme''\);\s*var theme = saved === ''dark'' \|\| saved === ''light''\s*\? saved\s*: \(window\.matchMedia.*?\);'
$portal = [regex]::Replace($portal, $portalPattern, 'var theme = <?= json_encode(tenant_theme_mode($tenant ?? null)) ?>;', [Text.RegularExpressions.RegexOptions]::Singleline)
$portal = $portal.Replace("document.documentElement.setAttribute('data-theme', 'light');", "document.documentElement.setAttribute('data-theme', <?= json_encode(tenant_theme_mode(`$tenant ?? null)) ?>);")
$files[$portalPath] = $portal

$driverPath = 'app\Views\layouts\driver.php'
$driver = $files[$driverPath]
$driver = Replace-Required $driver 'data-theme=""' 'data-theme="<?= e(tenant_theme_mode($tenant ?? null)) ?>"' 'driver/collector theme attribute'
$driver = Replace-Required $driver '<?= e(theme_color(''sidebar-bg'')) ?>' '<?= e($tenant?->primaryColor() ?? theme_color(''sidebar-bg'')) ?>' 'driver/collector theme color'
$driverPattern = 'var saved = localStorage\.getItem\(''wms_theme''\);\s*var theme = saved === ''dark'' \|\| saved === ''light''\s*\? saved\s*: \(window\.matchMedia.*?\);'
$driver = [regex]::Replace($driver, $driverPattern, 'var theme = <?= json_encode(tenant_theme_mode($tenant ?? null)) ?>;', [Text.RegularExpressions.RegexOptions]::Singleline)
$driver = $driver.Replace("document.documentElement.setAttribute('data-theme', 'light');", "document.documentElement.setAttribute('data-theme', <?= json_encode(tenant_theme_mode(`$tenant ?? null)) ?>);")
$files[$driverPath] = $driver

$topbarPath = 'app\Views\layouts\partials\topbar.php'
$topbar = $files[$topbarPath]
if ($topbar -notmatch 'data-theme-endpoint') {
    $buttonMatch = [regex]::Match($topbar, '(?s)<button\s+id="theme-toggle".*?</button>')
    if (-not $buttonMatch.Success) { throw 'Could not locate theme toggle in topbar; no project files were written.' }
    $button = $buttonMatch.Value
    $button = $button.Replace('<button id="theme-toggle"', '<button id="theme-toggle" data-theme-endpoint="<?= e(request_base_url() . ''/settings/theme'') ?>"')
    if ($topbar -match '(?s)<\?php if \(\$gate\?->allows\(''settings\.manage''\)\): \?>\s*<button\s+id="theme-toggle"') {
        $topbar = $topbar.Replace($buttonMatch.Value, $button)
    } else {
        $wrappedButton = "  <?php if (`$gate?->allows('settings.manage')): ?>`r`n" + $button + "`r`n  <?php endif; ?>"
        $topbar = $topbar.Replace($buttonMatch.Value, $wrappedButton)
    }
}
$files[$topbarPath] = $topbar

$jsPath = 'public\js\app.js'
$js = $files[$jsPath]
$oldInit = @'
      const saved = localStorage.getItem(this.KEY);
      const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
      const theme = saved || (prefersDark ? 'dark' : 'light');
'@
$newInit = @'
      const saved = document.documentElement.getAttribute('data-theme');
      const theme = saved === 'dark' || saved === 'light' ? saved : 'light';
'@
$js = Replace-Required $js $oldInit $newInit 'browser theme initialization'
$oldToggle = @'
      this.apply(current === 'dark' ? 'light' : 'dark');
'@
$newToggle = @'
      const next = current === 'dark' ? 'light' : 'dark';
      this.apply(next);
      const endpoint = document.getElementById('theme-toggle')?.dataset.themeEndpoint;
      if (endpoint) {
        fetch(endpoint, {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': window.WMS?.csrfToken || '', 'Accept': 'application/json' },
          body: new URLSearchParams({ theme: next }),
        }).then(response => { if (!response.ok) throw new Error('Theme preference was not saved'); })
          .catch(() => this.apply(current));
      }
'@
$js = Replace-Required $js $oldToggle $newToggle 'theme toggle persistence'
$files[$jsPath] = $js

# Write only after all target fragments have been found and prepared.
foreach ($path in $paths) {
    [IO.File]::WriteAllText((Join-Path $root $path), $files[$path], [Text.UTF8Encoding]::new($false))
}
Write-Output 'Saved one tenant-wide light/dark theme for admin, customer, driver, and collector portals. Backups were created beside the updated files.'
