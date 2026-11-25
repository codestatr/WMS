$ErrorActionPreference = 'Stop'
$root = 'C:\wamp64\www\WMS'
Set-Location -LiteralPath $root

$helperPath = 'app\Helpers\functions.php'
$portalPath = 'app\Views\layouts\portal.php'
$driverPath = 'app\Views\layouts\driver.php'
$paths = @($helperPath, $portalPath, $driverPath)
foreach ($path in $paths) {
    if (-not (Test-Path -LiteralPath $path)) { throw "Required project file not found: $path" }
    Copy-Item -LiteralPath $path -Destination ($path + '.before-tenant-theme.bak') -Force
}

$helper = [IO.File]::ReadAllText((Join-Path $root $helperPath))
$portal = [IO.File]::ReadAllText((Join-Path $root $portalPath))
$driver = [IO.File]::ReadAllText((Join-Path $root $driverPath))

$old = "return '<style>:root{--brand-800:'"
$new = "return '<style>:root,:root[data-theme=`"dark`"],:root:not([data-theme=`"light`"]){--brand-800:'"
if ($helper.Contains($old)) { $helper = $helper.Replace($old, $new) }
elseif (-not $helper.Contains($new)) { throw 'Could not locate tenant brand CSS declaration in functions.php; files were not changed.' }

$old = 'dir="<?= ($isRtl ?? false) ? ''rtl'' : ''ltr'' ?>">'
$new = 'dir="<?= ($isRtl ?? false) ? ''rtl'' : ''ltr'' ?>" data-theme="">'
if ($portal.Contains($old)) { $portal = $portal.Replace($old, $new) }
elseif (-not $portal.Contains($new)) { throw 'Could not locate portal html theme attribute; files were not changed.' }

$themeScript = @'
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('wms_theme');
        var theme = saved === 'dark' || saved === 'light'
          ? saved
          : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        document.documentElement.setAttribute('data-theme', theme);
      } catch (_) { document.documentElement.setAttribute('data-theme', 'light'); }
    })();
  </script>
'@
$portalTitle = '  <title><?= e($title ?? ''My Account'') ?> | <?= e(wms_brand_name($tenant ?? null)) ?></title>'
if (-not $portal.Contains($themeScript.Trim()) -and $portal.Contains($portalTitle)) {
    $portal = $portal.Replace($portalTitle, $portalTitle + "`r`n" + $themeScript.TrimEnd())
} elseif (-not $portal.Contains($themeScript.Trim())) { throw 'Could not locate portal title for theme bootstrap; files were not changed.' }

$oldMeta = '  <meta name="theme-color" content="<?= e(theme_color(''sidebar-bg'')) ?>">'
$newMeta = '  <meta name="theme-color" content="<?= e($tenant?->primaryColor() ?? theme_color(''sidebar-bg'')) ?>">'
if ($driver.Contains($oldMeta)) { $driver = $driver.Replace($oldMeta, $newMeta) }
elseif (-not $driver.Contains($newMeta)) { throw 'Could not locate driver theme-color metadata; files were not changed.' }

$driverTitle = '  <title><?= e($title) ?> | <?= e($appName) ?></title>'
if (-not $driver.Contains($themeScript.Trim()) -and $driver.Contains($driverTitle)) {
    $driver = $driver.Replace($driverTitle, $driverTitle + "`r`n`r`n" + $themeScript.TrimEnd())
} elseif (-not $driver.Contains($themeScript.Trim())) { throw 'Could not locate driver title for theme bootstrap; files were not changed.' }

[IO.File]::WriteAllText((Join-Path $root $helperPath), $helper, [Text.UTF8Encoding]::new($false))
[IO.File]::WriteAllText((Join-Path $root $portalPath), $portal, [Text.UTF8Encoding]::new($false))
[IO.File]::WriteAllText((Join-Path $root $driverPath), $driver, [Text.UTF8Encoding]::new($false))
Write-Output 'Tenant brand colours and saved light/dark theme are now applied in customer and driver/collector portals. Backups are beside the changed files.'
