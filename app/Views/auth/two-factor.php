<?php $method = $method ?? 'email'; $dest = $dest ?? ''; ?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>" data-theme="">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="theme-color" content="<?= e(theme_color('sidebar-bg')) ?>">
  <title><?= te('auth.two_factor.title') ?> - <?= e(wms_brand_name($tenant ?? null)) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
</head>
<body class="min-h-screen flex items-center justify-center bg-surface-tint px-4 py-12">
  <div class="w-full max-w-sm space-y-6">
    <?php include base_path('app/Views/partials/auth-brand.php'); ?>
    <div class="text-center">
      <?= ui_icon($method === 'sms' ? 'phone' : 'message', 'ui-icon text-5xl') ?>
      <h1 class="text-2xl font-bold text-brand-800 mt-2"><?= te('auth.two_factor.title') ?></h1>
      <p class="text-muted text-sm mt-1"><?= te('auth.two_factor.prompt', [':destination' => e($dest)]) ?></p>
    </div>
    <div class="card space-y-5">
      <?php foreach (\App\Core\Session::getFlash() as $type => $msgs): ?>
        <?php foreach ($msgs as $m): ?>
          <div class="panel-tint text-sm <?= $type === 'error' ? 'border-red-400 bg-red-50 text-red-800' : '' ?>"
               role="alert"><?= e($m) ?></div>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <form method="POST" action="/two-factor" novalidate>
        <?= csrf_field() ?>
        <label for="code" class="form-label"><?= te('auth.two_factor.code') ?></label>
        <input type="text" id="code" name="code"
               class="form-input text-center text-2xl tracking-widest"
               inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code"
               maxlength="6" required autofocus>
        <button type="submit" class="btn-primary w-full mt-4"><?= te('auth.two_factor.submit') ?></button>
      </form>
      <p class="text-center text-sm text-muted">
        <a href="/logout" class="text-link hover:underline"><?= te('nav.logout') ?></a>
      </p>
    </div>
  </div>
  <script>window.WMS={locale:<?= json_encode($locale) ?>,csrfToken:<?= json_encode(csrf_token()) ?>};</script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
