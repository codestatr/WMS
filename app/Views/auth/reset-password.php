<?php $errors = $errors ?? []; $token = $token ?? ''; ?>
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
          <div class="panel-tint text-sm" role="alert"><?= e($m) ?></div>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <?php if (!empty($errors['token'])): ?>
        <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm" role="alert">
          <?= e($errors['token'][0]) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="/reset-password" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">

        <div class="space-y-4">
          <div>
            <label for="password" class="form-label"><?= te('auth.reset.new_password') ?></label>
            <input type="password" id="password" name="password"
                   class="form-input <?= !empty($errors['password']) ? 'border-red-500' : '' ?>"
                   autocomplete="new-password" required autofocus
                   aria-describedby="pw-hint <?= !empty($errors['password']) ? 'err-pw' : '' ?>">
            <p id="pw-hint" class="text-xs text-muted mt-1"><?= te('auth.password.requirements', [':min' => password_min_length($tenant ?? null)]) ?></p>
            <?php if (!empty($errors['password'])): ?>
              <p id="err-pw" class="form-error" role="alert"><?= e($errors['password'][0]) ?></p>
            <?php endif; ?>
          </div>
          <div>
            <label for="password_confirmation" class="form-label"><?= te('auth.reset.confirm') ?></label>
            <input type="password" id="password_confirmation" name="password_confirmation"
                   class="form-input" autocomplete="new-password" required>
          </div>
        </div>
        <button type="submit" class="btn-primary w-full mt-5"><?= te('auth.reset.submit') ?></button>
      </form>
    </div>
  </div>
  <script>window.WMS={locale:<?= json_encode($locale) ?>,csrfToken:<?= json_encode(csrf_token()) ?>};</script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
