<?php $title = '404 Not Found'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>404 - <?= e(config('app.product_name', 'WMS')) ?></title>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
</head>
<body class="min-h-screen flex items-center justify-center bg-page text-base p-8">
  <div class="text-center max-w-md">
    <?= ui_icon('recycle', 'ui-icon text-7xl') ?>
    <h1 class="text-4xl font-bold text-brand-800 mt-4">404</h1>
    <p class="text-muted mt-2 text-lg">Page not found.</p>
    <a href="/" class="btn-primary mt-6 inline-flex">Go Home</a>
  </div>
</body>
</html>
