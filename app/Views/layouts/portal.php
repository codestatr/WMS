<!DOCTYPE html>
<html lang="<?= e($locale ?? 'en') ?>" dir="<?= ($isRtl ?? false) ? 'rtl' : 'ltr' ?>" data-theme="<?= e(tenant_theme_mode($tenant ?? null)) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="<?= e($tenant?->primaryColor() ?? theme_color('sidebar-bg')) ?>">
  <title><?= e($title ?? 'My Account') ?> | <?= e(wms_brand_name($tenant ?? null)) ?></title>
  <script>
    (function () {
      try {
        var theme = <?= json_encode(tenant_theme_mode($tenant ?? null)) ?>;
        document.documentElement.setAttribute('data-theme', theme);
      } catch (_) { document.documentElement.setAttribute('data-theme', <?= json_encode(tenant_theme_mode($tenant ?? null)) ?>); }
    })();
  </script>
  <link rel="stylesheet" href="<?= e(asset('css/app.min.css')) ?>">
  <?= tenant_brand_css($tenant) ?>
  <style>
    .skip-link{position:absolute;left:-9999px;top:0;z-index:999}
    .skip-link:focus{left:0;background:var(--sidebar-bg);color:var(--sidebar-text);padding:.5rem 1rem;z-index:9999}
    body.portal-body{background:var(--bg);color:var(--text)}
    .portal-topbar{background:var(--surface);color:var(--text);border-bottom:1px solid var(--surface-border)}
    .portal-shell{max-width:76rem}
    .portal-desktop-nav{padding:.25rem 0}
    .portal-nav-link{display:flex;align-items:center;gap:.5rem;padding:.55rem .65rem;border-radius:.375rem;font-size:.875rem;font-weight:500;transition:background-color 100ms ease,color 100ms ease}
    .portal-nav-link:hover{background:var(--surface-tint)}
    .portal-nav-link.active{background:var(--surface-tint);color:var(--text);font-weight:600}
    .portal-nav-link svg{width:1rem;height:1rem;flex:none}
    .portal-mobile-nav{overflow-x:auto;scrollbar-width:none}.portal-mobile-nav::-webkit-scrollbar{display:none}
    .portal-mobile-nav a{min-width:3.5rem;flex:1}.portal-mobile-nav a span:last-child{white-space:nowrap;font-size:.68rem}
    .portal-content{min-height:65vh}.portal-footer{padding-bottom:max(1rem,env(safe-area-inset-bottom))}
    @media(max-width:639px){.portal-topbar>div{min-height:4.5rem}.portal-content{padding-top:1rem}.portal-mobile-nav{padding-bottom:env(safe-area-inset-bottom)}}
  </style>
</head>
<body class="portal-body text-gray-900 antialiased min-h-screen">
  <a href="#main-content" class="skip-link"><?= te('common.skip_to_content') ?></a>

  <!-- Top bar -->
  <header class="portal-topbar sticky top-0 z-40">
    <div class="portal-shell mx-auto px-4 py-3 flex items-center justify-between">
      <a href="/portal" class="flex flex-col items-center justify-center gap-1 leading-tight">
        <?php if (tenant_logo_url($tenant)): ?>
          <img src="<?= e(tenant_logo_url($tenant)) ?>" alt="" class="h-9 w-9 object-contain rounded-sm bg-white p-1">
        <?php endif; ?>
        <span class="font-semibold text-xs"><?= e(wms_brand_name($tenant ?? null)) ?></span>
      </a>
      <?php if ($customer ?? null): ?>
        <div class="flex items-center gap-3">
          <span class="text-sm opacity-85 hidden sm:inline truncate max-w-32"><?= e($customer['name']) ?></span>
          <form method="POST" action="/portal/logout" class="inline">
            <?= csrf_field() ?>
            <button class="text-sm opacity-85 hover:opacity-100 underline">Sign out</button>
          </form>
        </div>
      <?php else: ?>
        <a href="/portal/login" class="text-sm opacity-85 hover:opacity-100">Sign in</a>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($customer ?? null): ?>
    <!-- Bottom navigation (mobile-first) -->
    <nav class="fixed bottom-0 inset-x-0 bg-white border-t border-gray-200 z-40 sm:hidden"
         aria-label="Portal navigation">
      <div class="portal-mobile-nav flex h-16">
        <?php
        $uri  = $_SERVER['REQUEST_URI'] ?? '';
        $navItems = [
          ['/portal',          'home', 'Home'],
          ['/portal/invoices', 'file', 'Invoices'],
          ['/portal/payments', 'wallet', 'Pay'],
          ['/portal/pickups',  'trash', 'Pickup'],
          ['/portal/tickets',  'ticket', 'Tickets'],
          ['/portal/rewards', 'wallet', 'Rewards'],
          ['/portal/profile',  'user', 'Profile'],
        ];
        $portalIcons = [
          'home' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 10 8-6 8 6v9a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>',
          'file' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h7l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm7 1v4h4M9 13h6m-6 4h6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
          'trash' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
          'ticket' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h10a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V7a2 2 0 0 1 2-2zm3 6h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
          'user' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M5 20a7 7 0 0 1 14 0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
          'wallet' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H18a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6.5A2.5 2.5 0 0 1 4 16.5zM4 8h16m-4 5h2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        ];
        foreach ($navItems as [$href, $icon, $label]):
          $active = rtrim($uri,'/')===$href || str_starts_with($uri, $href.'/');
        ?>
          <a href="<?= e($href) ?>"
             class="flex items-center justify-center gap-0.5 text-xs
                    <?= $active ? 'text-brand-800 font-semibold' : 'text-gray-500' ?>
                    min-h-touch"
             <?= $active ? 'aria-current="page"' : '' ?>>
            <span><?= $label ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    </nav>

    <!-- Sidebar (desktop) -->
    <div class="hidden sm:flex portal-shell mx-auto px-4 gap-5">
      <aside class="w-52 pt-6 shrink-0">
        <nav aria-label="Portal menu" class="portal-desktop-nav space-y-1 sticky top-24">
          <?php foreach ($navItems as [$href, $icon, $label]):
            $active = rtrim($uri,'/')===$href || str_starts_with($uri, $href.'/');
          ?>
            <a href="<?= e($href) ?>"
               class="portal-nav-link <?= $active ? 'active' : 'text-gray-700' ?>"
               <?= $active ? 'aria-current="page"' : '' ?>>
              <span class="w-5 h-5" aria-hidden="true"><?= $portalIcons[$icon] ?></span><?= $label ?>
            </a>
          <?php endforeach; ?>
        </nav>
      </aside>
      <main id="main-content" class="portal-content flex-1 py-6 min-w-0">
  <?php else: ?>
    <main id="main-content" class="max-w-md mx-auto px-4 py-8">
  <?php endif; ?>

  <!-- Flash messages -->
  <?php if ($flash = \App\Core\Session::flash('success')): ?>
    <div role="alert" class="mb-4 rounded-md bg-green-50 border border-green-200 px-4 py-3 text-green-800 text-sm"><?= e($flash) ?></div>
  <?php endif; ?>
  <?php if ($flash = \App\Core\Session::flash('error')): ?>
    <div role="alert" class="mb-4 rounded-md bg-red-50 border border-red-200 px-4 py-3 text-red-800 text-sm"><?= e($flash) ?></div>
  <?php endif; ?>
  <?php if ($flash = \App\Core\Session::flash('warning')): ?>
    <div role="alert" class="mb-4 rounded-md bg-yellow-50 border border-yellow-200 px-4 py-3 text-yellow-800 text-sm"><?= e($flash) ?></div>
  <?php endif; ?>

        <?= $content ?? '' ?>

  <?php if ($customer ?? null): ?>
      </main>
    </div>
    <!-- Bottom nav spacer -->
    <div class="h-20 sm:hidden"></div>
  <?php else: ?>
    </main>
  <?php endif; ?>

  <footer class="portal-footer border-t border-gray-200 bg-white mt-8">
    <div class="portal-shell mx-auto px-4 py-4 flex justify-between items-center text-xs text-gray-400 flex-wrap gap-2">
      <div class="flex gap-4">
        <a href="/privacy" class="hover:text-brand-800">Privacy</a>
        <a href="/terms" class="hover:text-brand-800">Terms</a>
        <a href="/faq" class="hover:text-brand-800">Help</a>
      </div>
      <?php if ($tenant?->footerCreditVisible()): ?>
        <span><?= e(footer_credit_text($locale ?? null)) ?></span>
      <?php endif; ?>
    </div>
  </footer>

  <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
