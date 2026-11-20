<?php $title = '500 Server Error'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>500 - <?= e(config('app.product_name', 'WMS')) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
</head>
<body class="min-h-screen flex items-center justify-center bg-page text-base p-8">
  <div class="text-center max-w-2xl">
    <?= ui_icon('alert', 'ui-icon text-7xl') ?>
    <h1 class="text-4xl font-bold text-brand-800 mt-4">500</h1>
    <p class="text-muted mt-2 text-lg">An unexpected error occurred. Please try again later.</p>
    <?php if (!empty($debug) && isset($e) && $e instanceof Throwable): ?>
      <details class="card mt-6 text-left">
        <summary class="cursor-pointer font-semibold"><?= t('common.auto.development_error_details') ?></summary>
        <p class="mt-3 break-words"><strong><?= e(get_class($e)) ?>:</strong> <?= e($e->getMessage()) ?></p>
        <p class="mt-2 text-sm break-words"><?= e($e->getFile()) ?> on line <?= (int)$e->getLine() ?></p>
      </details>
    <?php endif; ?>
    <a href="/dashboard" class="btn-primary mt-6 inline-flex"><?= t('common.auto.dashboard') ?></a>
  </div>
</body>
</html>
