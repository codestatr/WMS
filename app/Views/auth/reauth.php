<?php $errors = $errors ?? []; $next = $next ?? '/dashboard'; ?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>" dir="<?= $isRtl ? 'rtl' : 'ltr' ?>" data-theme="">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="theme-color" content="<?= e(theme_color('sidebar-bg')) ?>">
  <title><?= te('auth.reauth.title') ?> - <?= e(wms_brand_name($tenant ?? null)) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
</head>
<body class="min-h-screen flex items-center justify-center bg-surface-tint px-4 py-12">
  <div class="w-full max-w-sm space-y-6">
    <?php include base_path('app/Views/partials/auth-brand.php'); ?>
    <div class="text-center">
      <?= ui_icon('lock', 'ui-icon text-5xl') ?>
      <h1 class="text-xl font-bold text-brand-800 mt-2"><?= te('auth.reauth.title') ?></h1>
      <p class="text-muted text-sm mt-1"><?= te('auth.reauth.prompt') ?></p>
    </div>
    <div class="card space-y-5">
      <form method="POST" action="/reauth" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div>
          <label for="password" class="form-label"><?= te('auth.login.password') ?></label>
          <input type="password" id="password" name="password"
                 class="form-input <?= !empty($errors['password']) ? 'border-red-500' : '' ?>"
                 autocomplete="current-password" required autofocus>
          <?php if (!empty($errors['password'])): ?>
            <p class="form-error" role="alert"><?= e($errors['password'][0]) ?></p>
          <?php endif; ?>
        </div>
        <button type="submit" class="btn-primary w-full mt-4"><?= te('auth.reauth.submit') ?></button>
      </form>
    </div>
  </div>
  <script>window.WMS={locale:<?= json_encode($locale) ?>,csrfToken:<?= json_encode(csrf_token()) ?>};</script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
