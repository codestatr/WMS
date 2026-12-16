<?php $errors = $errors ?? []; ?>
<!DOCTYPE html>
<html lang="<?= e($locale ?? 'en') ?>" dir="<?= !empty($isRtl) ? 'rtl' : 'ltr' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title ?? 'Change Password') ?> | <?= e(wms_brand_name($tenant ?? null)) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
  <?= tenant_brand_css($tenant ?? null) ?>
</head>
<body class="min-h-screen flex items-center justify-center bg-surface-tint px-4 py-12">
  <main class="w-full max-w-md space-y-5">
    <?php include base_path('app/Views/partials/auth-brand.php'); ?>
    <section class="card space-y-4">
      <div>
        <h1 class="text-2xl font-bold text-brand-800"><?= t('common.auto.set_a_new_password') ?></h1>
        <p class="text-sm text-muted mt-2">You need to replace the initial staff password before continuing.</p>
      </div>
      <?php foreach ($errors as $messages): foreach ((array)$messages as $message): ?>
        <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm" role="alert"><?= e($message) ?></div>
      <?php endforeach; endforeach; ?>
      <form method="POST" action="/password/change" class="space-y-4">
        <?= csrf_field() ?>
        <div>
          <label for="password" class="form-label"><?= t('common.auto.new_password') ?></label>
          <input id="password" name="password" type="password" class="form-input" required autocomplete="new-password" autofocus>
          <p class="text-xs text-muted mt-1">At least <?= password_min_length($tenant ?? null) ?> characters with uppercase, lowercase, a number, and a symbol.</p>
        </div>
        <div>
          <label for="password_confirmation" class="form-label"><?= t('common.auto.confirm_new_password') ?></label>
          <input id="password_confirmation" name="password_confirmation" type="password" class="form-input" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn-primary w-full"><?= t('common.auto.save_password') ?></button>
      </form>
      <a href="/logout" class="block text-center text-sm text-link hover:underline">Sign out</a>
    </section>
  </main>
  <script>window.WMS={locale:<?= json_encode($locale ?? 'en') ?>,csrfToken:<?= json_encode(csrf_token()) ?>};</script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
