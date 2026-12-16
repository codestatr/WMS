<?php
$errors = $errors ?? [];
$old    = $old    ?? [];
$title  = $title  ?? t('auth.register.title');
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

    <div class="card space-y-5">
      <h2 class="text-lg font-semibold"><?= te('auth.register.title') ?></h2>

      <?php foreach (\App\Core\Session::getFlash() as $type => $msgs): ?>
        <?php foreach ($msgs as $m): ?>
          <div class="panel-tint text-sm" role="alert"><?= e($m) ?></div>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <form method="POST" action="/register" novalidate>
        <?= csrf_field() ?>

        <div class="space-y-4">

          <!-- Name -->
          <div>
            <label for="name" class="form-label"><?= te('auth.register.name') ?></label>
            <input type="text" id="name" name="name" value="<?= e($old['name'] ?? '') ?>"
                   class="form-input <?= !empty($errors['name']) ? 'border-red-500' : '' ?>"
                   autocomplete="name" required
                   <?= !empty($errors['name']) ? 'aria-describedby="err-name" aria-invalid="true"' : '' ?>>
            <?php if (!empty($errors['name'])): ?>
              <p id="err-name" class="form-error" role="alert"><?= e($errors['name'][0]) ?></p>
            <?php endif; ?>
          </div>

          <!-- Email -->
          <div>
            <label for="email" class="form-label">
              <?= te('auth.register.email') ?>
              <span class="text-muted text-xs ms-1">(<?= te('common.or_phone') ?: 'or phone below' ?>)</span>
            </label>
            <input type="email" id="email" name="email" value="<?= e($old['email'] ?? '') ?>"
                   class="form-input <?= !empty($errors['email']) ? 'border-red-500' : '' ?>"
                   autocomplete="email"
                   <?= !empty($errors['email']) ? 'aria-describedby="err-email" aria-invalid="true"' : '' ?>>
            <?php if (!empty($errors['email'])): ?>
              <p id="err-email" class="form-error" role="alert"><?= e($errors['email'][0]) ?></p>
            <?php endif; ?>
          </div>

          <!-- Phone -->
          <div>
            <label for="phone" class="form-label"><?= te('auth.register.phone') ?></label>
            <input type="tel" id="phone" name="phone" value="<?= e($old['phone'] ?? '') ?>"
                   class="form-input <?= !empty($errors['phone']) ? 'border-red-500' : '' ?>"
                   autocomplete="tel" placeholder="+254 7XX XXX XXX"
                   <?= !empty($errors['phone']) ? 'aria-describedby="err-phone" aria-invalid="true"' : '' ?>>
            <?php if (!empty($errors['phone'])): ?>
              <p id="err-phone" class="form-error" role="alert"><?= e($errors['phone'][0]) ?></p>
            <?php endif; ?>
          </div>

          <!-- Password -->
          <div>
            <label for="password" class="form-label"><?= te('auth.register.password') ?></label>
            <input type="password" id="password" name="password"
                   class="form-input <?= !empty($errors['password']) ? 'border-red-500' : '' ?>"
                   autocomplete="new-password" required
                   aria-describedby="password-hint <?= !empty($errors['password']) ? 'err-password' : '' ?>">
            <p id="password-hint" class="text-xs text-muted mt-1"><?= te('auth.password.requirements', [':min' => password_min_length($tenant ?? null)]) ?></p>
            <?php if (!empty($errors['password'])): ?>
              <p id="err-password" class="form-error" role="alert"><?= e($errors['password'][0]) ?></p>
            <?php endif; ?>
          </div>

          <!-- Confirm password -->
          <div>
            <label for="password_confirmation" class="form-label"><?= te('auth.register.confirm_password') ?></label>
            <input type="password" id="password_confirmation" name="password_confirmation"
                   class="form-input" autocomplete="new-password" required>
          </div>

        </div><!-- /.space-y-4 -->

        <button type="submit" class="btn-primary w-full mt-5">
          <?= te('auth.register.submit') ?>
        </button>
      </form>

      <p class="text-center text-sm text-muted">
        <?= te('auth.register.have_account') ?>
        <a href="/login" class="text-link font-medium hover:underline ms-1"><?= te('auth.login.submit') ?></a>
      </p>
    </div>

    <div class="text-center text-sm text-muted">
      <?php foreach (config('app.supported_locales', ['en','sw']) as $loc): ?>
        <a href="?locale=<?= e($loc) ?>" hreflang="<?= e($loc) ?>"
           class="mx-1 hover:text-primary <?= $loc === $locale ? 'font-semibold text-primary' : '' ?>">
          <?= e(strtoupper($loc)) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <script>window.WMS={locale:<?= json_encode($locale) ?>,csrfToken:<?= json_encode(csrf_token()) ?>};</script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
