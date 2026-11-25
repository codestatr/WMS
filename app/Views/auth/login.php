<?php
/**
 * Login view
 * Variables: $locale, $isRtl, $tenant, $title, $next, $errors, $old
 */
$errors = $errors ?? [];
$old    = $old    ?? [];
$next   = $next   ?? '/dashboard';

function authInput(string $field, string $type, string $labelKey, array $errors, array $old, string $autocomplete = ''): void {
    $hasErr = !empty($errors[$field]);
    $val    = e($old[$field] ?? '');
    $errId  = "err-{$field}";
    echo '<div>';
    echo '<label for="' . $field . '" class="form-label">' . te("auth.{$labelKey}") . '</label>';
    echo '<input type="' . $type . '" id="' . $field . '" name="' . $field . '" value="' . $val . '"'
       . ' class="form-input ' . ($hasErr ? 'border-red-500' : '') . '"'
       . ' autocomplete="' . $autocomplete . '"'
       . ($hasErr ? ' aria-describedby="' . $errId . '" aria-invalid="true"' : '')
       . ' required>';
    if ($hasErr) {
        echo '<p id="' . $errId . '" class="form-error" role="alert">' . e($errors[$field][0]) . '</p>';
    }
    echo '</div>';
}
?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>" data-theme="">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="theme-color" content="<?= e(theme_color('sidebar-bg')) ?>">
  <title><?= e($title) ?> - <?= e(wms_brand_name($tenant ?? null)) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
</head>
<body class="min-h-screen flex items-center justify-center bg-surface-tint px-4 py-12">

  <div class="w-full max-w-sm space-y-6">

    <?php include base_path('app/Views/partials/auth-brand.php'); ?>

    <!-- Card -->
    <div class="card space-y-5">
      <h2 class="text-lg font-semibold text-base"><?= te('auth.login.title') ?></h2>

      <!-- Flash messages -->
      <?php foreach (\App\Core\Session::getFlash() as $type => $msgs): ?>
        <?php foreach ($msgs as $msg): ?>
          <div class="panel-tint text-sm <?= $type === 'error' ? 'border-red-400 bg-red-50 text-red-800' : '' ?>"
               role="alert"><?= e($msg) ?></div>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <form method="POST" action="<?= e(asset('login')) ?>" novalidate data-no-spinner="0">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">

        <div class="space-y-4">
          <?php authInput('identifier', 'text', 'login.email_or_phone', $errors, $old, 'username') ?>
          <?php authInput('password',   'password', 'login.password', $errors, [], 'current-password') ?>
        </div>

        <div class="flex items-center justify-between mt-3">
          <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input type="checkbox" name="remember" value="1"
                   class="h-4 w-4 rounded border-input text-brand-800 focus-visible:ring-2 focus-visible:ring-focus">
            <?= te('auth.login.remember_me') ?>
          </label>
          <a href="<?= e(asset('forgot-password')) ?>" class="text-sm text-link hover:underline">
            <?= te('auth.login.forgot_password') ?>
          </a>
        </div>

        <button type="submit" class="btn-primary w-full mt-5">
          <?= te('auth.login.submit') ?>
        </button>
      </form>

      <p class="text-center text-sm text-muted">
        <?= te('auth.login.no_account') ?>
        <a href="<?= e(asset('register')) ?>" class="text-link font-medium hover:underline ms-1"><?= te('auth.login.register') ?></a>
      </p>
    </div>

    <!-- Language switcher -->
    <div class="text-center text-sm text-muted">
      <?php foreach (config('app.supported_locales', ['en', 'sw']) as $loc): ?>
        <a href="?locale=<?= e($loc) ?>" hreflang="<?= e($loc) ?>"
           class="mx-1 hover:text-primary <?= $loc === $locale ? 'font-semibold text-primary' : '' ?>">
          <?= e(strtoupper($loc)) ?>
        </a>
      <?php endforeach; ?>
    </div>

    <p class="text-center text-xs text-muted">
      <?php if (config('app.footer_credit_visible')): ?>
        <?= e(footer_credit_text($locale ?? null)) ?>
      <?php endif; ?>
    </p>
  </div>

  <script>window.WMS={locale:<?= json_encode($locale) ?>,csrfToken:<?= json_encode(csrf_token()) ?>};</script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
