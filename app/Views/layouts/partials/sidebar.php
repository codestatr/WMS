<?php
/**
 * Staff dashboard sidebar
 * Requires: $user, $gate, $locale, $tenant
 */

$_rawUri     = $_SERVER['REQUEST_URI'] ?? '/';
$_scriptBase = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$currentPath = ($_scriptBase && str_starts_with($_rawUri, $_scriptBase))
    ? substr($_rawUri, strlen($_scriptBase))
    : $_rawUri;
$currentPath = '/' . ltrim(explode('?', $currentPath)[0], '/');

$_baseUrl = request_base_url();
$roleSlug = $user['role_slug'] ?? '';

if (!function_exists('sidebarIcon')) {
    function sidebarIcon(string $name): string
    {
        $icons = [
            'dashboard' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 13.5h7V20H4zm9-9h7v7h-7zm0 10.5h7V20h-7zm-9-6.5h7v-7H4z" fill="currentColor"/></svg>',
            'users' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 18a4 4 0 0 0-8 0M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm7 7a3 3 0 0 0-2.1-2.9A5.3 5.3 0 0 1 17 15a4 4 0 0 1 0-8m-2 6.5A5.9 5.9 0 0 1 19 18v1M5 18a3 3 0 0 1 2.1-2.9A5.2 5.2 0 0 0 7 15a4 4 0 0 0 0-8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'home' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10.5 12 4l8 6.5V19a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'map' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18 3 20V6l6-2 6 2 6-2v14l-6 2-6-2zm0 0v-12m6 14V6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'calendar' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v3M17 3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a1 1 0 0 1 1-1z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'truck' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h11v9H3zm11 3h4l3 3v3h-7zm-2 9a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm10 0a2 2 0 1 0 0-4 2 2 0 0 0 0 4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'trash' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-8 0 1 12h10l1-12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'bus' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 15V7a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v8l-2 3H7zm2-8h10M7 12h10M8 18l-1 3m9-3 1 3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'file' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3h7l5 5v11a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm7 1v5h5M9 13h6M9 17h6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'wallet' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H18a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6.5A2.5 2.5 0 0 1 4 16.5zm0 0V9h14m0 6h2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'recycle' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7h10l-1.6 5H8.6zm2 10 3-8 3 8M6 8l-2 3 2 3m12-6 2 3-2 3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'chart' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19h16M7 16V9M12 16V5M17 16v-7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'ticket' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h10a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V7a2 2 0 0 1 2-2zm3 6h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'clipboard' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4h6a2 2 0 0 1 2 2v1h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h2V6a2 2 0 0 1 2-2zm0 8h6m-6 4h6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'signal' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 17V8m7 9V4m7 13v-7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'bell' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 17h5l-1.3-1.3A2 2 0 0 1 18 14.2V11a6 6 0 1 0-12 0v3.2a2 2 0 0 1-.7 1.5L4 17h5m6 0a3 3 0 1 1-6 0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'settings' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.5v2.2m0 14.6v2.2m8.5-8.5h-2.2M5.7 12H3.5m15.9 6.4-1.6-1.6M7.2 7.2 5.6 5.6m12.8 0-1.6 1.6M7.2 16.8l-1.6 1.6M12 8.3a3.7 3.7 0 1 1 0 7.4 3.7 3.7 0 0 1 0-7.4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'shield' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 5 6v5c0 4.3 2.5 7.9 7 10 4.5-2.1 7-5.7 7-10V6zm-1 7 2 2 3-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'globe' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zm0 0c2.7 2.9 4 6 4 9s-1.3 6.1-4 9c-2.7-2.9-4-6-4-9s1.3-6.1 4-9zm-8 9h16M12 3v18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'spark' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 9.5 9.5 2 12l7.5 2.5L12 22l2.5-7.5L22 12l-7.5-2.5L12 2z" fill="currentColor"/></svg>',
            'building' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V6l8-3 8 3v14M8 20v-7h8v7M10 9h.01M14 9h.01M10 12h.01M14 12h.01" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'grid' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h6v6H4zm10 0h6v6h-6zM4 14h6v6H4zm10 0h6v6h-6z" fill="currentColor"/></svg>',
            'logout' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3m11 9h7a1 1 0 0 0 1-1V4a1 1 0 0 0-1-1h-7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'external' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 5h5v5m-1.5-3.5L12 12m-1 0h3v3M6 7h6v10H6V7z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        ];

        return $icons[$name] ?? $icons['grid'];
    }
}

if (!function_exists('sidebarItem')) {
    function sidebarItem(string $href, string $icon, string $labelKey, string $currentPath, string $perm = '', $gate = null): void {
        $active   = ($currentPath === $href || str_starts_with($currentPath, $href.'/')) ? 'active' : '';
        if ($perm && $gate && !$gate->allows($perm)) return;
        $fullHref = request_base_url() . $href;
        $iconMarkup = sidebarIcon($icon);
        echo '<a href="' . e($fullHref) . '" class="sidebar-nav-item ' . $active . '" aria-current="' . ($active ? 'page' : 'false') . '">'
            . '<span class="sidebar-icon" aria-hidden="true">' . $iconMarkup . '</span>'
            . '<span>' . te($labelKey) . '</span>'
            . '</a>';
    }
}
if (!function_exists('sidebarCanSeeAny')) {
    function sidebarCanSeeAny(array $permissions, $gate): bool {
        foreach ($permissions as $permission) {
            if ($gate && $gate->allows($permission)) return true;
        }
        return false;
    }
}
if (!function_exists('sidebarGroupStart')) {
    function sidebarGroupStart(string $title, array $paths, string $currentPath): void {
        echo '<div class="sidebar-group"><p class="sidebar-group-title">' . e($title) . '</p>';
    }
}
?>

<div id="sidebar-backdrop" class="fixed inset-0 bg-black/40 z-30 hidden lg:hidden" aria-hidden="true"></div>

<aside id="sidebar"
       class="sidebar flex-col hidden lg:flex z-40 transition-transform"
       aria-label="<?= te('nav.sidebar_label') ?: 'Navigation' ?>">

  <div class="flex flex-col items-center gap-2 px-4 py-4 border-b border-white/10 text-center">
    <?php if (tenant_logo_url($tenant)): ?>
      <img src="<?= e(tenant_logo_url($tenant)) ?>"
           alt="<?= e($tenant->productName()) ?>" class="sidebar-logo">
    <?php else: ?>
      <!-- ASSET NEEDED: official WMS product logo. Temporary labeled slot until supplied. -->
      <span class="brand-asset-slot brand-asset-slot-sidebar" role="img" aria-label="Official WMS logo asset needed"><?= t('common.auto.logo_needed') ?></span>
    <?php endif; ?>

    <span class="font-bold text-white text-sm leading-tight">
      <?= e(wms_brand_name($tenant ?? null)) ?>
    </span>
  </div>

  <nav class="flex-1 py-3 overflow-y-auto px-2 space-y-2">
    <?php if (sidebarCanSeeAny(['reports.view','customers.view','properties.view'], $gate)): ?>
    <?php sidebarGroupStart('Overview', ['/dashboard','/customers','/properties'], $currentPath); ?>
      <?php sidebarItem('/dashboard', 'dashboard', 'nav.dashboard', $currentPath, 'reports.view', $gate); ?>
      <?php sidebarItem('/customers', 'users', 'nav.customers', $currentPath, 'customers.view', $gate); ?>
      <?php sidebarItem('/properties', 'home', 'nav.properties', $currentPath, 'properties.view', $gate); ?>
    </div>
    <?php endif; ?>

    <?php if (sidebarCanSeeAny(['hr.employees.view','payroll.view'], $gate)): ?>
    <?php sidebarGroupStart('People & Payroll', ['/hr','/my/leave','/my/payroll'], $currentPath); ?>
      <?php sidebarItem('/hr', 'users', 'nav.hr', $currentPath, 'hr.employees.view', $gate); ?>
      <?php sidebarItem('/hr/attendance', 'calendar', 'Attendance', $currentPath, 'hr.attendance.view', $gate); ?>
      <?php sidebarItem('/hr/leave', 'clipboard', 'Leave Requests', $currentPath, 'hr.leave.view', $gate); ?>
      <?php sidebarItem('/hr/payroll', 'wallet', 'Payroll', $currentPath, 'payroll.view', $gate); ?>
    </div>
    <?php endif; ?>

    <?php sidebarGroupStart('My Work', ['/my/leave','/my/payroll'], $currentPath); ?>
      <?php sidebarItem('/my/leave', 'calendar', 'My Leave', $currentPath); ?>
      <?php sidebarItem('/my/payroll', 'file', 'My Payslips', $currentPath); ?>
    </div>

    <?php if (sidebarCanSeeAny(['routes.view','schedules.view','pickups.view','bins.view','vehicles.view','collection_tasks.view','inventory.view'], $gate)): ?>
    <?php sidebarGroupStart(te('nav.group.collection') ?: 'Collection', ['/routes','/zones','/schedules','/pickup-requests','/tasks','/bins','/vehicles','/inventory'], $currentPath); ?>
      <?php sidebarItem('/routes', 'map', 'nav.routes', $currentPath, 'routes.view', $gate); ?>
      <?php sidebarItem('/zones', 'map', 'Zones', $currentPath, 'routes.view', $gate); ?>
      <?php sidebarItem('/schedules', 'calendar', 'nav.schedules', $currentPath, 'schedules.view', $gate); ?>
      <?php sidebarItem('/pickup-requests', 'truck', 'nav.pickups', $currentPath, 'pickups.view', $gate); ?>
      <?php sidebarItem('/tasks', 'clipboard', 'Collection Tasks', $currentPath, 'collection_tasks.view', $gate); ?>
      <?php sidebarItem('/bins', 'trash', 'nav.bins', $currentPath, 'bins.view', $gate); ?>
      <?php sidebarItem('/inventory', 'box', 'Equipment & Supplies', $currentPath, 'inventory.view', $gate); ?>
      <?php sidebarItem('/vehicles', 'bus', 'nav.vehicles', $currentPath, 'vehicles.view', $gate); ?>
    </div>
    <?php endif; ?>

    <?php if (sidebarCanSeeAny(['drivers.view','collectors.view'], $gate)): ?>
    <?php sidebarGroupStart(te('nav.group.people') ?: 'People', ['/drivers','/collectors'], $currentPath); ?>
      <?php sidebarItem('/drivers', 'users', 'nav.drivers', $currentPath, 'drivers.view', $gate); ?>
      <?php sidebarItem('/collectors', 'recycle', 'nav.collectors', $currentPath, 'collectors.view', $gate); ?>
    </div>
    <?php endif; ?>

    <?php if (sidebarCanSeeAny(['invoices.view','payments.view','subscriptions.view','plans.manage','payouts.view'], $gate)): ?>
    <?php sidebarGroupStart(te('nav.group.finance') ?: 'Finance', ['/invoices','/quotations','/payments','/payouts','/subscriptions','/plans'], $currentPath); ?>
      <?php sidebarItem('/invoices', 'file', 'nav.invoices', $currentPath, 'invoices.view', $gate); ?>
      <?php sidebarItem('/quotations', 'file', 'nav.quotations', $currentPath, 'invoices.view', $gate); ?>
      <?php sidebarItem('/payments', 'wallet', 'nav.payments', $currentPath, 'payments.view', $gate); ?>
      <?php sidebarItem('/payouts', 'wallet', 'nav.payouts', $currentPath, 'payouts.view', $gate); ?>
      <?php sidebarItem('/subscriptions', 'clipboard', 'nav.subscriptions', $currentPath, 'subscriptions.view', $gate); ?>
      <?php sidebarItem('/plans', 'file', 'nav.plans', $currentPath, 'plans.manage', $gate); ?>
    </div>
    <?php endif; ?>

    <?php if (sidebarCanSeeAny(['aggregation.view'], $gate)): ?>
    <?php sidebarGroupStart('Aggregation', ['/aggregation','/aggregation/buybacks'], $currentPath); ?>
      <?php sidebarItem('/aggregation', 'recycle', 'Aggregation Centres', $currentPath, 'aggregation.view', $gate); ?>
      <?php sidebarItem('/aggregation/buybacks', 'wallet', 'Buy-back Transactions', $currentPath, 'aggregation.view', $gate); ?>
    </div>
    <?php endif; ?>

    <?php if (sidebarCanSeeAny(['reports.view','tickets.view','waste.view'], $gate)): ?>
    <?php sidebarGroupStart(te('nav.group.admin') ?: 'Admin', ['/reports','/tickets','/waste'], $currentPath); ?>
      <?php sidebarItem('/reports', 'chart', 'nav.reports', $currentPath, 'reports.view', $gate); ?>
      <?php sidebarItem('/tickets', 'ticket', 'nav.support', $currentPath, 'tickets.view', $gate); ?>
      <?php sidebarItem('/waste', 'clipboard', 'nav.waste', $currentPath, 'waste.view', $gate); ?>
    </div>
    <?php endif; ?>

    <?php if (sidebarCanSeeAny(['epr.view','custody.view','compliance.view'], $gate)): ?>
    <?php sidebarGroupStart('Compliance', ['/compliance','/epr','/custody'], $currentPath); ?>
      <?php sidebarItem('/compliance', 'shield', 'Compliance Register', $currentPath, 'compliance.view', $gate); ?>
      <?php sidebarItem('/epr', 'clipboard', 'EPR Reports', $currentPath, 'epr.view', $gate); ?>
      <?php sidebarItem('/custody', 'recycle', 'Chain of Custody', $currentPath, 'custody.view', $gate); ?>
    </div>
    <?php endif; ?>

    <?php if (sidebarCanSeeAny(['announcements.view','rewards.view'], $gate)): ?>
    <?php sidebarGroupStart('Engagement', ['/announcements/manage','/rewards'], $currentPath); ?>
      <?php sidebarItem('/announcements/manage', 'bell', 'Manage Announcements', $currentPath, 'announcements.view', $gate); ?>
      <?php sidebarItem('/rewards', 'spark', 'Rewards', $currentPath, 'rewards.view', $gate); ?>
    </div>
    <?php endif; ?>

    <?php
    $tenantType = $tenant?->get('type', 'operator') ?? 'operator';
    if ($tenantType === 'county'):
    ?>
    <?php if (sidebarCanSeeAny(['county.view'], $gate)): ?><?php sidebarGroupStart('County', ['/county/dashboard','/county/operators','/county/compliance'], $currentPath); ?>
      <?php sidebarItem('/county/dashboard', 'building', 'nav.county_dash', $currentPath, 'county.view', $gate); ?>
      <?php sidebarItem('/county/operators', 'truck', 'County Operators', $currentPath, 'county.view', $gate); ?>
      <?php sidebarItem('/county/compliance', 'clipboard', 'County Compliance', $currentPath, 'county.view', $gate); ?>
    </div><?php endif; ?>
    <?php elseif ($tenantType === 'platform'): ?>
    <?php sidebarGroupStart('Platform', ['/platform/dashboard'], $currentPath); ?>
      <?php sidebarItem('/platform/dashboard', 'globe', 'nav.platform_dash', $currentPath, 'platform.admin', $gate); ?>
    </div>
    <?php endif; ?>

    <?php
    $flags = app(\App\Services\FeatureFlags::class);
    if ($flags->iotEnabled($tenant?->id()) && sidebarCanSeeAny(['iot.view','iot.acknowledge_alerts','iot.manage'], $gate)):
    ?>
    <?php sidebarGroupStart('IoT', ['/iot/devices','/iot/alerts','/iot/alert-rules'], $currentPath); ?>
      <?php sidebarItem('/iot/devices', 'signal', 'nav.iot_devices', $currentPath, 'iot.view', $gate); ?>
      <?php sidebarItem('/iot/alerts', 'bell', 'nav.iot_alerts', $currentPath, 'iot.acknowledge_alerts', $gate); ?>
      <?php sidebarItem('/iot/alert-rules', 'spark', 'nav.iot_rules', $currentPath, 'iot.manage', $gate); ?>
    </div>
    <?php endif; ?>

    <?php if (sidebarCanSeeAny(['settings.view','settings.manage','translations.view','users.view','permits.view','audit.view','privacy.view','privacy.manage'], $gate)): ?><?php sidebarGroupStart('System', ['/sms','/ussd/simulator','/translations','/staff','/settings','/permits','/audit-log','/privacy/requests'], $currentPath); ?>
      <?php sidebarItem('/sms', 'signal', 'nav.sms', $currentPath, 'settings.view', $gate); ?>
      <?php sidebarItem('/ussd/simulator', 'spark', 'nav.ussd_sim', $currentPath, 'settings.manage', $gate); ?>
      <?php sidebarItem('/translations', 'globe', 'nav.translations', $currentPath, 'translations.view', $gate); ?>
      <?php sidebarItem('/staff', 'users', 'nav.staff', $currentPath, 'users.view', $gate); ?>
      <?php sidebarItem('/settings', 'settings', 'nav.settings', $currentPath, 'settings.view', $gate); ?>
      <?php sidebarItem('/permits', 'shield', 'nav.permits', $currentPath, 'permits.view', $gate); ?>
      <?php sidebarItem('/audit-log', 'shield', 'Audit Log', $currentPath, 'audit.view', $gate); ?>
      <?php sidebarItem('/privacy/requests', 'shield', 'Privacy Requests', $currentPath, 'privacy.view', $gate); ?>
    </div><?php endif; ?>

    <?php if (($tenantType ?? '') === 'operator' && in_array($roleSlug,['manager','super_admin','receptionist'],true)): ?><a href="<?= e($_baseUrl.'/portal') ?>" target="_blank"
       class="sidebar-portal-link">
      <span class="sidebar-icon" aria-hidden="true"><?= sidebarIcon('external') ?></span>
      <span><?= t('common.auto.customer_portal') ?></span>
    </a><?php endif; ?>
  </nav>

  <div class="border-t border-white/10 px-4 py-3 flex items-center gap-3">
    <div class="flex-1 min-w-0">
      <p class="text-sm font-semibold text-white truncate"><?= e($user['name'] ?? '') ?></p>
      <p class="text-xs text-white/60 truncate"><?= e($user['role_slug'] ?? '') ?></p>
    </div>
    <a href="<?= e($_baseUrl.'/logout') ?>"
       class="text-white/60 hover:text-white text-sm p-1 rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white"
       title="<?= te('nav.logout') ?>"
       aria-label="<?= te('nav.logout') ?>"><?= sidebarIcon('logout') ?></a>
  </div>
</aside>
