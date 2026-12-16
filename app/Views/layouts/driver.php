<?php
/**
 * Driver / Collector PWA layout
 * Mobile-first. Large touch targets. Green header. Offline-ready.
 */
$locale  = $locale ?? 'en';
$isRtl   = $isRtl  ?? false;
$dir     = $isRtl ? 'rtl' : 'ltr';
$title   = $title  ?? 'Driver App';
$appName = wms_brand_name($tenant ?? null);
$isCollector = (($user['role_slug'] ?? '') === 'community_collector') || !empty($collector);
$fieldNav = $isCollector
    ? [['/collector/jobs', 'clipboard', 'Jobs'], ['/collector/earnings', 'wallet', 'Earnings'], ['/collector/profile', 'user', 'Profile']]
    : [['/driver/jobs', 'clipboard', 'Jobs'], ['/driver/summary', 'clipboard', 'Summary'], ['/driver/end-of-day', 'check', 'End day'], ['/driver/profile', 'user', 'Profile']];
?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>" dir="<?= $dir ?>"
      data-theme="<?= e(tenant_theme_mode($tenant ?? null)) ?>"
      data-locale="<?= e($locale) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="theme-color" content="<?= e($tenant?->primaryColor() ?? theme_color('sidebar-bg')) ?>">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <title><?= e($title) ?> | <?= e($appName) ?></title>

  <script>
    (function () {
      try {
        var theme = <?= json_encode(tenant_theme_mode($tenant ?? null)) ?>;
        document.documentElement.setAttribute('data-theme', theme);
      } catch (_) { document.documentElement.setAttribute('data-theme', <?= json_encode(tenant_theme_mode($tenant ?? null)) ?>); }
    })();
  </script>

  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
  <?= tenant_brand_css($tenant) ?>
  <link rel="manifest"   href="<?= asset('manifest.json') ?>">
  <?php if (tenant_logo_url($tenant)): ?>
  <link rel="icon" href="<?= e(tenant_logo_url($tenant)) ?>">
  <?php endif; ?>
  <!-- ASSET NEEDED: official WMS favicon and touch icon. No fallback art is shipped. -->
</head>
<body class="bg-page text-base min-h-screen flex flex-col max-w-lg mx-auto">

  <!-- PWA header -->
  <header class="pwa-header flex items-center justify-between">
    <button type="button" onclick="history.back()"
            class="p-2 -ms-1 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
            aria-label="<?= te('action.back') ?>">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="<?= $isRtl ? 'M9 5l7 7-7 7' : 'M15 19l-7-7 7-7' ?>"/>
      </svg>
    </button>
    <div class="flex flex-col items-center leading-tight text-center">
      <span class="pwa-brand-mark" aria-hidden="true">
      <?php if (tenant_logo_url($tenant)): ?>
        <img src="<?= e(tenant_logo_url($tenant)) ?>" alt="">
      <?php else: ?>
        <span class="font-bold"><?= e(mb_strtoupper(mb_substr($appName, 0, 1))) ?></span>
      <?php endif; ?>
      </span>
      <span class="text-[0.65rem] opacity-80"><?= e($appName) ?></span>
      <h1 class="text-xs font-semibold"><?= e($title) ?></h1>
    </div>
    <span id="offline-queue-badge" class="hidden text-[0.65rem] rounded bg-amber-200 text-amber-950 px-2 py-1" aria-live="polite"></span>
  </header>

  <!-- Offline banner (hidden by default; shown by SW) -->
  <div id="offline-banner"
       class="hidden bg-amber-100 border-b border-amber-300 text-amber-900 text-sm text-center px-4 py-2"
       role="alert">
    <?= te('common.offline_mode') ?: 'You are offline. Changes will sync when reconnected.' ?>
  </div>

  <main id="pwa-content" class="flex-1 p-4 space-y-4" tabindex="-1">
    <?= $content ?? '' ?>
  </main>

  <!-- Bottom navigation (PWA) -->
  <nav class="sticky bottom-0 bg-surface border-t border-surface flex justify-around py-1 z-30"
       aria-label="<?= te('nav.bottom_nav') ?: 'App navigation' ?>">
    <?php foreach ($fieldNav as [$href, $icon, $label]): ?>
      <a href="<?= e($href) ?>"
         class="flex flex-col items-center gap-0.5 p-2 min-w-touch min-h-touch text-xs text-muted hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
        <?= ui_icon($icon, 'ui-icon text-xl') ?>
        <span><?= e($label) ?></span>
      </a>
    <?php endforeach; ?>
    <form method="POST" action="/logout" class="flex">
      <?= csrf_field() ?>
      <button type="submit" class="flex min-w-touch min-h-touch flex-col items-center justify-center gap-0.5 p-2 text-xs text-muted hover:text-red-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
        <?= ui_icon('logout', 'ui-icon text-xl') ?>
        <span>Sign out</span>
      </button>
    </form>
  </nav>

  <script>
    window.WMS = {
      locale:    <?= json_encode($locale) ?>,
      csrfToken: <?= json_encode(csrf_token()) ?>,
      baseUrl:   <?= json_encode(rtrim(config('app.url'), '/')) ?>,
      isRtl:     <?= $isRtl ? 'true' : 'false' ?>,
    };
  </script>
  <script src="<?= asset('js/app.js') ?>" defer></script>
  <script src="<?= asset('js/pwa-offline.js') ?>" defer></script>
  <script>
    // Service worker registration
    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register(<?= json_encode(asset('sw.js')) ?>).catch(() => {});
    }
    // Offline detection
    window.addEventListener('offline', () => {
      document.getElementById('offline-banner')?.classList.remove('hidden');
    });
    window.addEventListener('online', () => {
      document.getElementById('offline-banner')?.classList.add('hidden');
    });
  </script>
</body>
</html>
