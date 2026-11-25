$ErrorActionPreference = 'Stop'
$root = 'C:\wamp64\www\WMS'
Set-Location -LiteralPath $root

$controllerPath = 'app\Controllers\Admin\StaffController.php'
$viewPath = 'app\Views\admin\staff\index.php'
$routesPath = 'routes\web.php'

foreach ($path in @($controllerPath, $viewPath, $routesPath)) {
    if (-not (Test-Path -LiteralPath $path)) { throw "Required project file not found: $path" }
    Copy-Item -LiteralPath $path -Destination ($path + '.before-manual-otp.bak') -Force
}

$controller = [IO.File]::ReadAllText((Join-Path $root $controllerPath))
$view = [IO.File]::ReadAllText((Join-Path $root $viewPath))
$routes = [IO.File]::ReadAllText((Join-Path $root $routesPath))

if ($controller -notmatch 'function generateVerificationCode\(') {
    $marker = '    public function resetPassword(Request $request, Response $response): Response'
    if (-not $controller.Contains($marker)) { throw 'Could not locate resetPassword() in StaffController.php; no files were changed.' }
    $method = @'
    public function generateVerificationCode(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('users.manage');
        $tenantId = (int)$request->get('tenant')->id();
        $staffId = (int)$request->route('id');
        $db = Database::getInstance();
        $staff = $db->selectOne(
            "SELECT u.id, u.name FROM users u JOIN roles r ON r.id=u.role_id
             WHERE u.id=? AND u.tenant_id=? AND u.status='pending' AND u.deleted_at IS NULL
               AND r.slug NOT IN ('customer','platform_owner','super_admin')
             LIMIT 1",
            [$staffId, $tenantId]
        );

        if (!$staff) {
            Session::flash('error', 'A verification code can only be generated for a pending staff account.');
            return $response->redirect('/staff');
        }

        $otp = $this->users->generateOtp($staffId, 'staff_phone_verify');
        Session::flash('info', 'Verification code for ' . $staff['name'] . ': ' . $otp . '. It expires in 10 minutes; share it directly with the staff member.');
        return $response->redirect('/staff');
    }

'@
    $controller = $controller.Replace($marker, $method + $marker)
}

if ($view -notmatch 'Generate verification code') {
    $marker = '<td><div class="flex flex-wrap gap-2">'
    if (-not $view.Contains($marker)) { throw 'Could not locate staff row actions in index.php; no files were changed.' }
    $button = @'
<td><div class="flex flex-wrap gap-2">
                <?php if (($person['status'] ?? '') === 'pending'): ?>
                  <form method="POST" action="/staff/<?= (int)$person['id'] ?>/verification-code"><?= csrf_field() ?><button class="btn-secondary" type="submit">Generate verification code</button></form>
                <?php endif; ?>
'@
    $view = $view.Replace($marker, $button.TrimEnd())
}

if ($routes -notmatch '/staff/\{id\}/verification-code') {
    $marker = "  `$r->post('/staff',        'Admin\StaffController@store');"
    if (-not $routes.Contains($marker)) { throw 'Could not locate staff creation route in web.php; no files were changed.' }
    $routes = $routes.Replace($marker, $marker + "`r`n  `$r->post('/staff/{id}/verification-code', 'Admin\StaffController@generateVerificationCode');")
}

[IO.File]::WriteAllText((Join-Path $root $controllerPath), $controller, [Text.UTF8Encoding]::new($false))
[IO.File]::WriteAllText((Join-Path $root $viewPath), $view, [Text.UTF8Encoding]::new($false))
[IO.File]::WriteAllText((Join-Path $root $routesPath), $routes, [Text.UTF8Encoding]::new($false))
Write-Output 'Installed the pending-staff verification-code action. Backups were created beside the three changed files.'
