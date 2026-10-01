<?php
$errors = $errors ?? [];
$old = $old ?? [];
?>
<!DOCTYPE html>
<html lang="<?= e($locale ?? 'en') ?>" dir="<?= !empty($isRtl) ? 'rtl' : 'ltr' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title ?? 'Verify Staff Phone') ?> | <?= e(wms_brand_name($tenant ?? null)) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
  <?= tenant_brand_css($tenant ?? null) ?>
</head>
<body class="min-h-screen flex items-center justify-center bg-surface-tint px-4 py-12">
  <main class="w-full max-w-md space-y-5">
    <?php include base_path('app/Views/partials/auth-brand.php'); ?>
    <section class="card space-y-4">
      <div>
        <h1 class="text-2xl font-bold text-brand-800">Verify your staff account</h1>
        <p class="text-sm text-muted mt-2">Enter the six digit code sent to your phone after signing in with your staff password. The code expires after 10 minutes.</p>
      </div>

      <?php foreach (\App\Core\Session::getFlash() as $messages): foreach ($messages as $message): ?>
        <div class="panel-tint text-sm" role="status"><?= e($message) ?></div>
      <?php endforeach; endforeach; ?>

      <?php foreach ($errors as $messages): foreach ((array)$messages as $message): ?>
        <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm" role="alert"><?= e($message) ?></div>
      <?php endforeach; endforeach; ?>

      <form method="POST" action="/staff/verify" class="space-y-4">
        <?= csrf_field() ?>
        <div>
          <label for="staff_code" class="form-label">Six digit code</label>
          <input id="staff_code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" class="form-input" autocomplete="one-time-code" required>
        </div>
        <button type="submit" class="btn-primary w-full">Verify Phone</button>
      </form>

      <form method="POST" action="/staff/verify/resend">
        <?= csrf_field() ?>
        <button type="submit" class="btn-secondary w-full">Resend code</button>
      </form>
      <p class="text-center text-sm"><a href="/login" class="text-link hover:underline">Back to sign in</a></p>
    </section>
  </main>
  <script>window.WMS={locale:<?= json_encode($locale ?? 'en') ?>,csrfToken:<?= json_encode(csrf_token()) ?>};</script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
