<?php /* Platform super-admin dashboard */ ?>
<div class="space-y-5">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= ui_icon('globe') ?> <?= t('common.auto.platform_admin') ?></h2>
    <div class="flex gap-2 flex-wrap">
      <a href="/platform/tenants"       class="btn-secondary text-sm"><?= t('common.auto.all_tenants') ?></a>
      <a href="/platform/billing"      class="btn-secondary text-sm"><?= t('common.auto.subscription_billing') ?></a>
      <a href="/platform/feature-flags" class="btn-secondary text-sm"><?= t('common.auto.feature_flags') ?></a>
      <a href="/platform/health"        class="btn-secondary text-sm"><?= t('common.auto.system_health') ?></a>
    </div>
  </div>

  <!-- Tenant stats -->
  <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
    <?php foreach ([
      ['Total Tenants', (int)($tenantStats['total']??0),     'text-brand-800'],
      ['Active',        (int)($tenantStats['active']??0),    'text-green-700'],
      ['Trial',         (int)($tenantStats['trial']??0),     'text-yellow-600'],
      ['Suspended',     (int)($tenantStats['suspended']??0), 'text-red-600'],
    ] as [$lbl,$val,$cls]): ?>
      <div class="card text-center"><p class="text-2xl font-bold <?= $cls ?>"><?= $val ?></p><p class="text-xs text-muted"><?= $lbl ?></p></div>
    <?php endforeach; ?>
  </div>

  <!-- Customer payment volume across managed tenants; platform subscription billing is not configured. -->
  <div class="card">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.platform_revenue') ?></h3>
      <p class="text-xs text-muted">These totals are completed tenant customer payments. SaaS subscription invoices are tracked separately.</p>
      <span class="text-xs text-muted">KES</span>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted"><?= t('common.auto.this_month') ?></p>
        <p class="text-xl font-bold text-brand-800"><?= format_money((int)($revenueSummary['revenue_month'] ?? 0), 'KES') ?></p>
      </div>
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted">All time</p>
        <p class="text-xl font-bold text-green-700"><?= format_money((int)($revenueSummary['revenue_total'] ?? 0), 'KES') ?></p>
      </div>
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted"><?= t('common.auto.active_tenants') ?></p>
        <p class="text-xl font-bold text-brand-800"><?= (int)($tenantStats['active'] ?? 0) ?></p>
      </div>
    </div>
  </div>

  <!-- Revenue trend -->
  <div class="card">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.revenue_trend') ?></h3>
      <span class="text-xs text-muted">Last 6 months</span>
    </div>
    <?php if (!empty($revenueTrend)): ?>
      <div class="space-y-2">
        <?php foreach ($revenueTrend as $row): ?>
          <div class="flex items-center justify-between gap-3 text-sm">
            <span class="text-muted"><?= e($row['month'] ?? '') ?></span>
            <div class="flex-1 mx-3 h-2 rounded-sm bg-gray-200 overflow-hidden">
              <?php
                $max = max(array_map(fn($r) => (int)($r['total_minor'] ?? 0), $revenueTrend));
                $val = (int)($row['total_minor'] ?? 0);
                $width = $max > 0 ? max(8, round(($val / $max) * 100)) : 0;
              ?>
              <div class="h-full bg-brand-800" style="width: <?= $width ?>%"></div>
            </div>
            <span class="font-medium text-brand-800"><?= format_money((int)($row['total_minor'] ?? 0), 'KES') ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="text-sm text-muted">No completed payments yet.</p>
    <?php endif; ?>
  </div>

  <!-- Feature flags -->
  <div class="card">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.feature_flags') ?></h3>
      <a href="/platform/feature-flags" class="text-xs text-link hover:underline">Manage →</a>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted">Enabled</p>
        <p class="text-xl font-bold text-green-700"><?= (int)($featureFlagSummary['enabled'] ?? 0) ?></p>
      </div>
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted"><?= t('common.auto.total_entries') ?></p>
        <p class="text-xl font-bold text-brand-800"><?= (int)($featureFlagSummary['total'] ?? 0) ?></p>
      </div>
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted"><?= t('common.auto.unique_flags') ?></p>
        <p class="text-xl font-bold text-brand-800"><?= (int)($featureFlagSummary['unique_flags'] ?? 0) ?></p>
      </div>
    </div>
  </div>

  <!-- Queue depths -->
  <div class="card">
    <h3 class="font-semibold text-sm mb-3"><?= t('common.auto.queue_depths') ?></h3>
    <div class="grid grid-cols-4 gap-3">
      <?php foreach ([
        ['Notifications', $queueDepths['notifications']],
        ['Webhooks',      $queueDepths['webhooks']],
        ['Tax Invoices',  $queueDepths['tax_invoices']],
        ['IoT Dead',      $queueDepths['iot_dead']],
      ] as [$lbl,$val]): ?>
        <div class="text-center border border-surface rounded-lg p-3">
          <p class="text-xl font-bold <?= $val>0?'text-orange-600':'text-green-700' ?>"><?= $val ?></p>
          <p class="text-xs text-muted"><?= $lbl ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Recent tenants -->
  <div class="card p-0 overflow-x-auto">
    <div class="px-4 py-3 border-b border-surface flex items-center justify-between">
      <span class="font-semibold text-sm"><?= t('common.auto.recent_tenants') ?></span>
      <a href="/platform/tenants" class="text-xs text-link hover:underline">All →</a>
    </div>
    <table class="table-brand">
      <thead><tr><th>Name</th><th>Type</th><th>Country</th><th>Plan</th><th>Status</th><th>Created</th><th><span class="sr-only"><?= t('common.auto.impersonate') ?></span></th></tr></thead>
      <tbody>
        <?php foreach ($recent as $t): ?>
          <tr>
            <td class="font-medium text-sm"><?= e($t['name']) ?></td>
            <td class="text-xs"><span class="badge badge-info text-xs"><?= e(ucfirst($t['type'])) ?></span></td>
            <td class="text-xs text-muted"><?= e($t['country']) ?></td>
            <td class="text-xs text-muted"><?= e($t['plan']) ?></td>
            <td><span class="badge <?= $t['status']==='active'?'badge-success':($t['status']==='trial'?'badge-warning':'badge-danger') ?> text-xs"><?= e(ucfirst($t['status'])) ?></span></td>
            <td class="text-xs text-muted"><?= e(substr($t['created_at'],0,10)) ?></td>
            <td class="text-end">
              <form method="POST" action="/platform/tenants/<?= (int)$t['id'] ?>/impersonate" class="inline">
                <?= csrf_field() ?>
                <button class="text-xs text-link hover:underline"
                        data-confirm="Impersonate tenant: <?= e($t['name']) ?>?"><?= t('common.auto.impersonate') ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <p class="text-xs text-muted">Audit today: <?= $auditToday ?> events logged.</p>
</div>
