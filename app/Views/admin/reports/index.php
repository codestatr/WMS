<?php /* Reports landing page */ ?>
<div class="reports-page space-y-5">
  <div class="reports-intro"><p class="dashboard-eyebrow">Performance & insights</p>
  <h2 class="text-xl font-bold text-brand-800">Reports</h2>

  </div>
  <!-- Subscription summary -->
  <?php if (!empty($subSummary)): ?>
    <div class="grid grid-cols-4 gap-3">
      <?php foreach ([
        ['Active',    (int)($subSummary['active']    ?? 0), 'text-green-700'],
        ['Paused',    (int)($subSummary['paused']    ?? 0), 'text-yellow-600'],
        ['Cancelled', (int)($subSummary['cancelled'] ?? 0), 'text-red-600'],
        ['Total',     (int)($subSummary['total']     ?? 0), 'text-brand-800'],
      ] as [$lbl,$val,$cls]): ?>
        <div class="card text-center">
          <p class="text-2xl font-bold <?= $cls ?>"><?= number_format($val) ?></p>
          <p class="text-xs text-muted"><?= $lbl ?> <?= t('common.auto.subscriptions') ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <!-- Report cards -->
  <div class="reports-grid grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php
    $reports = [
      ['/reports/revenue',     '', 'Revenue Report',       'Payments, outstanding balances, revenue by plan and customer'],
      ['/reports/aging',       '', 'Customer Aging',       'Accounts-receivable aging: current, 30/60/90+ day buckets'],
      ['/reports/collections', '', 'Collection Performance','Completion rates by route, daily volume trends'],
      ['/reports/routes',      '', 'Route Efficiency',     'Route-level completion and missed-collection analysis'],
      ['/reports/waste',       '', 'Waste Tonnage',        'Waste collected by category and month, levy summary'],
      ['/levies/report',       '', 'County Levy Report',   'Levy amounts by category and disposal facility'],
    ];
    foreach ($reports as [$href, $icon, $title, $desc]):
    ?>
      <a href="<?= e($href) ?>"
         class="report-link card hover:border-brand-300 hover:bg-brand-50 transition-colors group space-y-2">
        <h3 class="font-semibold group-hover:text-brand-800"><?= e($title) ?></h3>
        <p class="text-sm text-muted"><?= e($desc) ?></p>
      </a>
    <?php endforeach; ?>
  </div>
</div>
