<?php
$channel  = $channel  ?? 'email';
$destMask = $destMask ?? '';
?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>" data-theme="">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="theme-color" content="<?= e(theme_color('sidebar-bg')) ?>">
  <title><?= te('auth.verify.title') ?> - <?= e(wms_brand_name($tenant ?? null)) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
</head>
<body class="min-h-screen flex items-center justify-center bg-surface-tint px-4 py-12">
  <div class="w-full max-w-sm space-y-6">
    <?php include base_path('app/Views/partials/auth-brand.php'); ?>
    <div class="text-center">
      <?= ui_icon('message', 'ui-icon text-5xl') ?>
      <h1 class="text-2xl font-bold text-brand-800 mt-2"><?= te('auth.verify.title') ?></h1>
      <p class="text-muted text-sm mt-1">
        <?= te('auth.verify.sent', [':destination' => e($destMask)]) ?>
      </p>
    </div>

    <div class="card space-y-5">
      <?php foreach (\App\Core\Session::getFlash() as $type => $msgs): ?>
        <?php foreach ($msgs as $m): ?>
          <div class="panel-tint text-sm <?= $type === 'error' ? 'border-red-400 bg-red-50 text-red-800' : '' ?>"
               role="alert"><?= e($m) ?></div>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <form method="POST" action="/verify" novalidate>
        <?= csrf_field() ?>
        <div>
          <label for="code" class="form-label"><?= te('auth.verify.code') ?></label>
          <input type="text" id="code" name="code"
                 class="form-input text-center text-2xl tracking-widest"
                 inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code"
                 maxlength="6" required autofocus
                 aria-describedby="code-hint">
          <p id="code-hint" class="text-xs text-muted mt-1 text-center">
            <?= te('auth.verify.code_hint') ?: 'Enter the 6-digit code' ?>
          </p>
        </div>
        <button type="submit" class="btn-primary w-full mt-4"><?= te('auth.verify.submit') ?></button>
      </form>

      <form method="POST" action="/verify/resend" class="text-center">
        <?= csrf_field() ?>
        <button type="submit" class="text-sm text-link hover:underline">
          <?= te('auth.verify.resend') ?>
        </button>
      </form>
    </div>
  </div>
  <script>window.WMS={locale:<?= json_encode($locale) ?>,csrfToken:<?= json_encode(csrf_token()) ?>};</script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
