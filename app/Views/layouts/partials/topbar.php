<?php
/**
 * Staff dashboard top bar
 * Requires: $user, $locale, $tenant
 */
$supportedLocales = config('app.supported_locales', ['en', 'sw']);
$currentPath      = $_SERVER['REQUEST_URI'] ?? '/';
?>
<header class="topbar" role="banner">

  <!-- Mobile menu button -->
  <button id="sidebar-toggle"
          type="button"
          class="lg:hidden p-2 rounded text-brand-800 hover:bg-brand-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
          aria-controls="sidebar"
          aria-expanded="false"
          aria-label="<?= te('nav.toggle_menu') ?: 'Toggle menu' ?>">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
    </svg>
  </button>

  <!-- Wordmark (hidden on desktop - shown in sidebar) -->
  <a href="/dashboard" class="wordmark lg:hidden">
    <?= e(wms_brand_name($tenant ?? null)) ?>
  </a>

  <!-- Workspace identity (desktop) -->
  <a href="/dashboard" class="topbar-context hidden 2xl:flex items-center gap-3" aria-label="<?= e(wms_brand_name($tenant ?? null)) ?> dashboard">
    <span class="topbar-brand-mark">
      <?php if (tenant_logo_url($tenant ?? null)): ?>
        <img src="<?= e(tenant_logo_url($tenant ?? null)) ?>" alt="">
      <?php else: ?>
        <?= e(mb_strtoupper(mb_substr(wms_brand_name($tenant ?? null), 0, 1))) ?>
      <?php endif; ?>
    </span>
    <span class="topbar-context-copy">
      <span class="topbar-context-brand"><?= e(wms_brand_name($tenant ?? null)) ?></span>
      <span class="topbar-context-title"><?= e($title ?? t('nav.dashboard')) ?></span>
    </span>
  </a>

  <!-- Global search -->
  <form action="/search" method="GET" role="search" class="topbar-search hidden md:flex items-center">
    <label for="global-search" class="sr-only"><?= te('action.search') ?></label>
    <input id="global-search"
           type="search"
           name="q"
           placeholder="<?= te('action.search') ?>…"
           class="form-input text-sm"
           autocomplete="off">
  </form>

  <!-- Language switcher -->
  <div class="relative" id="locale-switcher-wrap">
    <button type="button"
            id="locale-switcher-btn"
            class="flex items-center gap-1 px-3 py-2 text-sm rounded hover:bg-brand-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
            aria-haspopup="listbox"
            aria-expanded="false"
            aria-label="<?= te('common.language') ?: 'Language' ?>: <?= e(strtoupper($locale)) ?>">
      <span aria-hidden="true" class="w-4 h-4"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M3 12h18M12 3c2.5 2.5 3.5 5.5 3.5 9s-1 6.5-3.5 9c-2.5-2.5-3.5-5.5-3.5-9S9.5 5.5 12 3z" fill="none" stroke="currentColor" stroke-width="1.5"/></svg></span>
      <span><?= e(strtoupper($locale)) ?></span>
      <?= ui_icon('chevron-down') ?>
    </button>
    <ul role="listbox"
        id="locale-switcher-list"
        aria-label="<?= te('common.language') ?: 'Language' ?>"
        class="absolute end-0 mt-1 w-36 bg-surface border border-surface rounded-md shadow-sm py-1 hidden z-50">
      <?php foreach ($supportedLocales as $loc): ?>
        <li role="option"
            aria-selected="<?= $loc === $locale ? 'true' : 'false' ?>"
            class="<?= $loc === $locale ? 'font-semibold text-primary' : 'text-base' ?>">
          <a href="?locale=<?= e($loc) ?>"
             class="block px-4 py-2 text-sm hover:bg-surface-tint <?= $loc === $locale ? 'text-primary' : '' ?>"
             hreflang="<?= e($loc) ?>">
            <?= e(strtoupper($loc)) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <!-- Dark/light mode toggle -->
  <?php if ($gate?->allows('settings.manage')): ?>
  <button id="theme-toggle"
          data-theme-endpoint="<?= e(request_base_url() . '/settings/theme') ?>"
          type="button"
          class="p-2 rounded hover:bg-brand-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
          aria-label="Toggle dark mode">
    <span id="theme-icon" aria-hidden="true"><?= ui_icon('moon') ?></span>
  </button>
  <?php endif; ?>

  <!-- Notification bell -->
  <button type="button"
          class="relative p-2 rounded hover:bg-brand-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus"
          aria-label="<?= te('nav.notifications') ?: 'Notifications' ?>">
    <span aria-hidden="true" class="w-4 h-4"><svg viewBox="0 0 24 24"><path d="M18 10a6 6 0 0 0-12 0c0 4-2 5-2 6h16c0-1-2-2-2-6m-8 9h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></span>
    <?php
    // Unread notification count - set in controller
    $unread = $unreadNotifications ?? 0;
    if ($unread > 0):
    ?>
    <span class="absolute top-1 end-1 flex h-4 w-4 items-center justify-center rounded-sm bg-red-600 text-white text-xs font-bold"
          aria-label="<?= $unread ?> unread">
      <?= min($unread, 99) ?>
    </span>
    <?php endif; ?>
  </button>

  <!-- Profile dropdown (simplified) -->
  <a href="/profile"
     class="flex items-center gap-2 px-2 py-1 rounded hover:bg-brand-50 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus">
    <span class="w-8 h-8 rounded-md bg-brand-800 text-white flex items-center justify-center font-semibold text-xs" aria-hidden="true">
      <?= e(mb_strtoupper(mb_substr($user['name'] ?? 'U', 0, 1))) ?>
    </span>
    <span class="hidden md:block"><?= e(explode(' ', $user['name'] ?? '')[0]) ?></span>
  </a>

</header>
