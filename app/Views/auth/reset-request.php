<?php $errors = $errors ?? []; ?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>" data-theme="">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="theme-color" content="<?= e(theme_color('sidebar-bg')) ?>">
  <title><?= te('auth.reset.title') ?> - <?= e(wms_brand_name($tenant ?? null)) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
</head>
<body class="min-h-screen flex items-center justify-center bg-surface-tint px-4 py-12">
  <div class="w-full max-w-sm space-y-6">
    <?php include base_path('app/Views/partials/auth-brand.php'); ?>
    <div class="text-center">
      <?= ui_icon('lock', 'ui-icon text-5xl') ?>
      <h1 class="text-2xl font-bold text-brand-800 mt-2"><?= te('auth.reset.title') ?></h1>
    </div>
    <div class="card space-y-5">
      <?php foreach (\App\Core\Session::getFlash() as $type => $msgs): ?>
        <?php foreach ($msgs as $m): ?>
          <div class="panel-tint text-sm <?= $type === 'success' ? 'border-green-400' : '' ?>" role="alert"><?= e($m) ?></div>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <form method="POST" action="/forgot-password" novalidate>
        <?= csrf_field() ?>
        <div>
          <label for="email" class="form-label"><?= te('auth.reset.email') ?></label>
          <input type="email" id="email" name="email"
                 class="form-input <?= !empty($errors['email']) ? 'border-red-500' : '' ?>"
                 autocomplete="email" required autofocus>
          <?php if (!empty($errors['email'])): ?>
            <p class="form-error" role="alert"><?= e($errors['email'][0]) ?></p>
          <?php endif; ?>
        </div>
        <button type="submit" class="btn-primary w-full mt-4"><?= te('auth.reset.submit') ?></button>
      </form>
      <p class="text-center text-sm text-muted">
        <a href="/login" class="text-link hover:underline">← <?= te('auth.login.submit') ?></a>
      </p>
    </div>
  </div>
  <script>window.WMS={locale:<?= json_encode($locale) ?>,csrfToken:<?= json_encode(csrf_token()) ?>};</script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
