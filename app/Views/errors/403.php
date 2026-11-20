<?php $title = '403 Forbidden'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>403 - <?= e(config('app.product_name', 'WMS')) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
</head>
<body class="min-h-screen flex items-center justify-center bg-page text-base p-8">
  <div class="text-center max-w-md">
    <?= ui_icon('lock', 'ui-icon text-7xl') ?>
    <h1 class="text-4xl font-bold text-brand-800 mt-4">403</h1>
    <p class="text-muted mt-2 text-lg"><?= e($message ?? 'You do not have permission to access this page.') ?></p>
    <a href="/dashboard" class="btn-primary mt-6 inline-flex"><?= t('common.auto.dashboard') ?></a>
  </div>
</body>
</html>
