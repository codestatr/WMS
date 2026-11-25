<?php
/**
 * Master layout - staff dashboard
 *
 * Variables expected:
 *   $title       string   Page title
 *   $locale      string   BCP-47 locale code
 *   $isRtl       bool     RTL direction flag
 *   $tenant      TenantScope|null
 *   $user        array|null
 *   $gate        Gate|null
 *   $content     string   Rendered page body (captured with ob_start())
 *   $bodyClass   string   Optional extra body classes
 */

$locale    = $locale    ?? 'en';
$isRtl     = $isRtl     ?? false;
$dir       = $isRtl ? 'rtl' : 'ltr';
$title     = $title     ?? t('nav.dashboard');
$bodyClass = $bodyClass ?? '';
$appName   = wms_brand_name($tenant ?? null);
$logoPath  = $tenant?->get('logo_path') ?? null;
$flashData = \App\Core\Session::getFlash();
$csrfToken = csrf_token();
$themeMode = tenant_theme_mode($tenant ?? null);
?>
<!DOCTYPE html>
<html lang="<?= e($locale) ?>" dir="<?= $dir ?>"
      data-theme="<?= e($themeMode) ?>"
      data-locale="<?= e($locale) ?>"
      data-low-data="<?= e(\App\Core\Session::get('low_data_mode', '0')) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e($csrfToken) ?>">
  <meta name="theme-color" media="(prefers-color-scheme: light)" content="<?= e(theme_color('sidebar-bg')) ?>">
  <meta name="theme-color" media="(prefers-color-scheme: dark)"  content="<?= e(theme_color('sidebar-bg-dark')) ?>">
  <title><?= e($title) ?> | <?= e($appName) ?></title>

  <!-- Apply the saved theme before CSS paints to prevent a dark flash on navigation. -->
  <script>
    (function () {
      try {
        var theme = <?= json_encode($themeMode) ?>;
        document.documentElement.setAttribute('data-theme', theme);
      } catch (_) {
        document.documentElement.setAttribute('data-theme', <?= json_encode($themeMode) ?>);
      }
    })();
  </script>

  <?php if (!empty($canonicalUrl)): ?>
  <link rel="canonical" href="<?= e($canonicalUrl) ?>">
  <?php endif; ?>

  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
  <?= tenant_brand_css($tenant) ?>
  <link rel="manifest"   href="<?= asset('manifest.json') ?>">
  <?php if ($logoPath && tenant_logo_url($tenant)): ?>
  <link rel="icon" href="<?= e(tenant_logo_url($tenant)) ?>">
  <?php endif; ?>
  <!-- ASSET NEEDED: official WMS favicon and touch icon. No fallback art is shipped. -->

  <?php if (in_array($locale, ['am', 'ti'])): ?>
  <link rel="preload" href="<?= asset('fonts/NotoSansEthiopic-Regular.woff2') ?>" as="font" type="font/woff2" crossorigin>
  <?php endif; ?>

  <?php if ($isRtl): ?>
  <style>/* RTL overrides applied via Tailwind logical utilities */</style>
  <?php endif; ?>

  <?php if (!empty($headExtra)): ?>
  <?= $headExtra ?>
  <?php endif; ?>
</head>
<body class="flex h-screen bg-page text-base overflow-hidden <?= e($bodyClass) ?>"
      data-locale="<?= e($locale) ?>">

  <!-- Skip navigation link (accessibility) -->
  <a href="#main-content" class="skip-link"><?= te('common.skip_to_content', [], $locale) ?: 'Skip to main content' ?></a>

  <!-- ── SIDEBAR ──────────────────────────────────────────────────────── -->
  <?php include __DIR__ . '/partials/sidebar.php'; ?>

  <!-- ── MAIN AREA ────────────────────────────────────────────────────── -->
  <div class="flex flex-col flex-1 min-w-0 overflow-hidden">

    <!-- Top bar -->
    <?php include __DIR__ . '/partials/topbar.php'; ?>

    <!-- Flash messages -->
    <?php include __DIR__ . '/partials/flash.php'; ?>

    <!-- Page content -->
    <main id="main-content" class="flex-1 overflow-y-auto p-4 md:p-6 focus:outline-none" tabindex="-1">
      <?= $content ?? '' ?>
    </main>

    <!-- Footer -->
    <footer class="px-6 py-3 text-xs text-muted border-t border-surface text-end">
      <?php if (config('app.footer_credit_visible') && !($tenant?->get('footer_credit_visible') === 0)): ?>
        <?= e(footer_credit_text($locale)) ?> &mdash;
      <?php endif; ?>
      &copy; <?= date('Y') ?> <?= e($appName) ?>
    </footer>
  </div>

  <!-- Toast container -->
  <div id="toast-container" class="toast-container" role="status" aria-live="polite" aria-atomic="true"></div>

  <!-- Core JS -->
  <script src="<?= asset('js/app.js') ?>" defer></script>

  <!-- Locale bundle for JS -->
  <script>
    window.WMS = {
      locale:    <?= json_encode($locale) ?>,
      csrfToken: <?= json_encode($csrfToken) ?>,
      baseUrl:   <?= json_encode(rtrim(config('app.url'), '/')) ?>,
      isRtl:     <?= $isRtl ? 'true' : 'false' ?>,
    };
  </script>
  <script src="<?= asset("js/i18n/{$locale}.json") ?>" type="application/json" id="i18n-bundle"></script>

  <?php if (!empty($footerExtra)): ?>
  <?= $footerExtra ?>
  <?php endif; ?>

  <!-- Flash → toast init -->
  <script>
  (function() {
    const flash = <?= json_encode($flashData) ?>;
    if (window.WmsToast && flash) {
      Object.entries(flash).forEach(([type, msgs]) =>
        msgs.forEach(msg => window.WmsToast(type, msg))
      );
    }
  })();
  </script>
</body>
</html>
