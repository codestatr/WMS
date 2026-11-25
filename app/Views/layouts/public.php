<!DOCTYPE html>
<html lang="<?= e($locale ?? 'en') ?>" dir="<?= ($isRtl ?? false) ? 'rtl' : 'ltr' ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= e(wms_brand_name($tenant ?? null)) ?>">
  <title><?= e($title ?? '') ?> | <?= e(wms_brand_name($tenant ?? null)) ?></title>

  <!-- Skip link -->
  <style>
    .skip-link{position:absolute;left:-9999px;top:0;z-index:999}
    .skip-link:focus{left:0;background:var(--sidebar-bg);color:var(--sidebar-text);padding:.5rem 1rem}
  </style>
  <link rel="stylesheet" href="<?= asset('css/app.min.css') ?>">
  <?= tenant_brand_css($tenant) ?>

</head>
<body class="bg-gray-50 text-gray-900 antialiased">
  <a href="#main-content" class="skip-link"><?= te('common.skip_to_content') ?></a>

  <!-- Public top nav -->
  <header class="bg-white border-b border-gray-200">
    <div class="max-w-5xl mx-auto px-4 py-3 flex items-center justify-between gap-4">
      <a href="/" class="flex flex-col items-center justify-center gap-1 leading-tight">
        <?php if (tenant_logo_url($tenant)): ?>
          <img src="<?= e(tenant_logo_url($tenant)) ?>" alt="" class="h-9 w-9 object-contain rounded-sm bg-white p-1">
        <?php endif; ?>
        <span class="font-bold text-brand-800 text-xs"><?= e(wms_brand_name($tenant ?? null)) ?></span>
      </a>
      <nav class="flex items-center gap-5 text-sm" aria-label="Public navigation">
        <a href="/calendar"       class="text-gray-600 hover:text-brand-800 <?= str_starts_with($_SERVER['REQUEST_URI']??'','/calendar')?'font-semibold text-brand-800':'' ?>"><?= te('public.nav_calendar') ?></a>
        <a href="/sorting-guide"  class="text-gray-600 hover:text-brand-800 <?= str_starts_with($_SERVER['REQUEST_URI']??'','/sorting-guide')?'font-semibold text-brand-800':'' ?>"><?= te('public.nav_sorting') ?></a>
        <a href="/report-dumping" class="text-gray-600 hover:text-brand-800 <?= str_starts_with($_SERVER['REQUEST_URI']??'','/report-dumping')?'font-semibold text-brand-800':'' ?>"><?= te('public.nav_report') ?></a>
        <a href="/faq"            class="text-gray-600 hover:text-brand-800 <?= str_starts_with($_SERVER['REQUEST_URI']??'','/faq')?'font-semibold text-brand-800':'' ?>"><?= te('public.nav_faq') ?></a>
        <a href="/login"          class="btn-primary text-sm py-1 px-3"><?= te('auth.login.title') ?></a>
      </nav>
    </div>
  </header>

  <main id="main-content" class="max-w-5xl mx-auto px-4 py-8">
    <?php if ($flash = \App\Core\Session::flash('success')): ?>
      <div role="alert" class="mb-4 rounded-lg bg-green-50 border border-green-200 px-4 py-3 text-green-800 text-sm">
        <?= e($flash) ?>
      </div>
    <?php endif; ?>
    <?php if ($flash = \App\Core\Session::flash('error')): ?>
      <div role="alert" class="mb-4 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-red-800 text-sm">
        <?= e($flash) ?>
      </div>
    <?php endif; ?>

    <?= $content ?? '' ?>
  </main>

  <footer class="border-t border-gray-200 bg-white mt-12">
    <div class="max-w-5xl mx-auto px-4 py-6 flex flex-wrap items-center justify-between gap-4 text-xs text-gray-500">
      <div class="flex gap-4">
        <a href="/privacy" class="hover:text-brand-800"><?= te('common.privacy_policy') ?></a>
        <a href="/terms"   class="hover:text-brand-800"><?= te('common.terms') ?></a>
        <a href="/faq"     class="hover:text-brand-800"><?= te('public.nav_faq') ?></a>
      </div>
      <?php if ($tenant?->footerCreditVisible()): ?>
        <span><?= e(footer_credit_text($locale ?? null)) ?></span>
      <?php endif; ?>
    </div>
  </footer>

  <script src="/assets/js/app.js" defer></script>
</body>
</html>
