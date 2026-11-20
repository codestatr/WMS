<?php
$revDelta   = $revenueLastMonth > 0
    ? round(($revenueMonth - $revenueLastMonth) / $revenueLastMonth * 100, 1)
    : ($revenueMonth > 0 ? 100.0 : 0.0);
$revDeltaPos = $revDelta >= 0;
$dashboardIcons = [
  'revenue' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19h16M7 16V9m5 7V5m5 11v-7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
  'outstanding' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18H6zM9 7h6m-6 4h6m-6 4h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
  'collections' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M6 7v12h12V7M9 4h6v3M9 11h6m-6 4h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
  'subscriptions' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h14v14H5zM8 9h8m-8 4h8m-8 4h5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
  'tickets' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h10a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V7a2 2 0 0 1 2-2zm3 6h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
  'collectors' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M5 20a7 7 0 0 1 14 0m-2-9a3 3 0 0 1 3 3m-2 6a5 5 0 0 0-3-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
    'payment' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H18a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6.5A2.5 2.5 0 0 1 4 16.5zM4 9h16m-6 5h3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
    'customer' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M5 20a7 7 0 0 1 14 0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
    'collection' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M6 7v12h12V7M9 4h6v3M9 11h6m-6 4h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    'ticket' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h10a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V7a2 2 0 0 1 2-2zm3 6h4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
];
?>
<div class="dashboard-page space-y-5">
  <div class="dashboard-intro">
  <header class="dashboard-heading">
    <div>
      <p class="dashboard-eyebrow"><?= e(wms_brand_name($tenant ?? null)) ?></p>
      <h1><?= te('nav.dashboard') ?></h1>
      <?php $welcomeName = trim((string)($user['name'] ?? '')); $welcomeName = $welcomeName !== '' ? explode(' ', $welcomeName)[0] : ''; ?>
      <?php if ($welcomeName !== ''): ?><p class="text-sm font-semibold mt-1"><?= e(te('dashboard.welcome') ?: 'Welcome') ?>, <?= e($welcomeName) ?></p><?php endif; ?>
      <p class="dashboard-date"><?= e(date('l, j F Y')) ?></p>
    </div>
  </header>
  </div>
  <!-- KPI cards -->
  <div class="dashboard-kpis grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">

    <?php
    $cards = [
      ['icon'=>'revenue','label'=>te('dashboard.revenue_month'),'value'=>format_money($revenueMonth,$currency),
       'sub'=> te('dashboard.vs_last_month', ['delta' => ($revDeltaPos?'+':'').$revDelta]),
       'sub_class'=> $revDeltaPos ? 'text-green-600' : 'text-red-600',
       'href'=>'/reports/revenue'],

      ['icon'=>'outstanding','label'=>te('dashboard.outstanding'),'value'=>format_money($outstanding,$currency),
       'sub'=> te('dashboard.overdue_invoices', ['count' => $overdueCount]),
       'sub_class'=> $overdueCount>0?'text-red-600':'text-muted',
       'href'=>'/reports/aging'],

      ['icon'=>'collections','label'=>te('dashboard.collections_today'),'value'=>$collectionsToday,
       'sub'=> te('dashboard.scheduled', ['count' => $scheduledToday]),
       'sub_class'=>'text-muted',
       'href'=>'/reports/collections'],

      ['icon'=>'subscriptions','label'=>te('dashboard.active_subscriptions'),'value'=>number_format($activeSubs),
       'sub'=> te('dashboard.across_plans'),
       'sub_class'=>'text-muted',
       'href'=>'/subscriptions'],

      ['icon'=>'tickets','label'=>te('dashboard.open_tickets'),'value'=>$openTickets,
       'sub'=> $openTickets>0?te('dashboard.need_attention'):te('dashboard.all_resolved'),
       'sub_class'=> $openTickets>0?'text-orange-600':'text-green-600',
       'href'=>'/tickets'],

      ['icon'=>'collectors','label'=>te('dashboard.pending_collectors'),'value'=>$pendingCollectors,
       'sub'=> te('dashboard.payout_batches', ['count' => $pendingPayouts]),
       'sub_class'=> ($pendingCollectors+$pendingPayouts)>0?'text-yellow-700':'text-muted',
       'href'=>'/collectors'],
    ];
    foreach ($cards as $c):
    ?>
      <a href="<?= e($c['href']) ?>"
         class="dashboard-kpi flex flex-col gap-1 transition-colors group">
        <span class="dashboard-kpi-icon" aria-hidden="true"><?= $dashboardIcons[$c['icon']] ?></span>
        <p class="dashboard-kpi-label"><?= e($c['label']) ?></p>
        <p class="dashboard-kpi-value"><?= e((string)$c['value']) ?></p>
        <p class="dashboard-kpi-note <?= $c['sub_class'] ?>"><?= e($c['sub']) ?></p>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Charts row -->
  <div class="dashboard-analytics grid grid-cols-1 md:grid-cols-2 gap-4">

    <!-- Revenue sparkline -->
    <div class="card space-y-2">
      <div class="flex items-center justify-between">
        <h3 class="font-semibold text-sm"><?= te('dashboard.revenue_trend') ?></h3>
        <a href="/reports/revenue" class="text-xs text-link hover:underline"><?= te('dashboard.full_report') ?></a>
      </div>
      <canvas id="revenue-chart" height="112" aria-label="Revenue trend chart" role="img"></canvas>
    </div>

    <!-- Collections sparkline -->
    <div class="card space-y-2">
      <div class="flex items-center justify-between">
        <h3 class="font-semibold text-sm"><?= te('dashboard.collections_trend') ?></h3>
        <a href="/reports/collections" class="text-xs text-link hover:underline"><?= te('dashboard.full_report') ?></a>
      </div>
      <canvas id="collections-chart" height="112" aria-label="Collections trend chart" role="img"></canvas>
    </div>
  </div>

  <!-- Bottom row: activity + routes + alerts -->
  <div class="dashboard-lower grid grid-cols-1 lg:grid-cols-3 gap-4">

    <!-- Activity feed -->
    <div class="card lg:col-span-2 space-y-3">
      <h3 class="font-semibold text-sm"><?= te('dashboard.recent_activity') ?></h3>
      <?php if (empty($activity)): ?>
        <p class="text-sm text-muted">No activity yet.</p>
      <?php else: ?>
        <ul class="divide-y divide-surface">
          <?php foreach ($activity as $a): ?>
            <li class="py-2.5 flex items-center gap-3">
              <span class="w-4 h-4 text-brand-800 flex-shrink-0" aria-hidden="true"><?= $dashboardIcons[$a['icon']] ?? $dashboardIcons['ticket'] ?></span>
              <div class="flex-1 min-w-0">
                <p class="text-sm font-medium truncate"><?= e($a['label'] ?? '') ?></p>
                <p class="text-xs text-muted"><?= e(ucfirst($a['type'])) ?> · <?= e(substr($a['occurred_at'] ?? '', 0, 16)) ?></p>
              </div>
              <?php if (!empty($a['amount_minor'])): ?>
                <span class="text-sm font-semibold text-green-700 flex-shrink-0">
                  <?= format_money((int)$a['amount_minor'], $currency) ?>
                </span>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <!-- Right column: routes + alerts -->
    <div class="space-y-4">

      <!-- Top routes -->
      <?php if (!empty($topRoutes)): ?>
        <div class="card space-y-2">
          <h3 class="font-semibold text-sm"><?= te('dashboard.top_routes') ?></h3>
          <?php foreach ($topRoutes as $r): ?>
            <div>
              <div class="flex justify-between text-xs mb-0.5">
                <span class="truncate"><?= e($r['route_name']) ?></span>
                <span class="font-medium"><?= $r['rate'] ?>%</span>
              </div>
              <div class="w-full bg-gray-200 rounded-sm h-1.5" role="progressbar"
                   aria-valuenow="<?= (int)$r['rate'] ?>" aria-valuemin="0" aria-valuemax="100">
                <div class="bg-brand-800 h-1.5 rounded-sm"
                     style="width:<?= min(100,(int)$r['rate']) ?>%"></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Expiry alerts -->
      <?php if (!empty($expiringPermits) || !empty($expiringCompliance)): ?>
        <div class="card space-y-2">
          <h3 class="font-semibold text-sm text-orange-700"><?= te('dashboard.expiring_soon') ?></h3>
          <?php foreach ($expiringPermits as $p): ?>
            <div class="flex justify-between text-xs">
              <a href="/permits" class="text-link hover:underline truncate"><?= e($p['permit_type']) ?></a>
              <span class="text-orange-600 flex-shrink-0 ms-2"><?= e(substr($p['expiry_date'],0,10)) ?></span>
            </div>
          <?php endforeach; ?>
          <?php foreach ($expiringCompliance as $c): ?>
            <div class="flex justify-between text-xs">
              <a href="/compliance" class="text-link hover:underline truncate"><?= e($c['doc_name']) ?></a>
              <span class="text-orange-600 flex-shrink-0 ms-2"><?= e(substr($c['expiry_date'],0,10)) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
// Inline chart rendering - minimal canvas bar chart; no external deps
(function () {
  const revData  = <?= json_encode(array_map(fn($r) => ['d' => $r['date'], 'v' => (int)$r['amount_minor']], $revenueTrend), JSON_THROW_ON_ERROR) ?>;
  const colData  = <?= json_encode(array_map(fn($r) => ['d' => $r['date'], 'v' => (int)$r['count']], $collectionsTrend), JSON_THROW_ON_ERROR) ?>;

  function drawBar(canvasId, data, color, emptyLabel) {
    const canvas = document.getElementById(canvasId);
    if (!canvas || !canvas.getContext) return;
    const ctx = canvas.getContext('2d');
    const ratio = window.devicePixelRatio || 1;
    const W = Math.max(canvas.clientWidth || 600, 1);
    const H = Number(canvas.getAttribute('height')) || 112;
    canvas.width = Math.round(W * ratio);
    canvas.height = Math.round(H * ratio);
    canvas.style.height = H + 'px';
    ctx.scale(ratio, ratio);
    const max = Math.max(...data.map(d => d.v), 1);
    const pad = { top: 8, right: 2, bottom: 8, left: 2 };
    const plotW = W - pad.left - pad.right;
    const plotH = H - pad.top - pad.bottom;
    const slot = plotW / Math.max(data.length, 1);
    const barW = Math.max(2, Math.min(12, slot * 0.48));

    ctx.clearRect(0, 0, W, H);
    ctx.strokeStyle = getComputedStyle(document.documentElement).getPropertyValue('--surface-border').trim() || <?= json_encode(theme_color('surface-border')) ?>;
    ctx.lineWidth = 1;
    [0, 0.5, 1].forEach(fraction => {
      const y = pad.top + plotH * fraction;
      ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(W - pad.right, y); ctx.stroke();
    });
    const hasValues = data.some(d => d.v > 0);
    if (!hasValues) {
      ctx.fillStyle = getComputedStyle(document.documentElement).getPropertyValue('--text-muted').trim() || <?= json_encode(theme_color('text-muted')) ?>;
      ctx.font = '12px system-ui, sans-serif';
      ctx.textAlign = 'center';
      ctx.fillText(emptyLabel, W / 2, H / 2 + 4);
      return;
    }
    data.forEach((d, i) => {
      if (d.v <= 0) return;
      const barH = Math.max(2, Math.round((d.v / max) * plotH));
      const x    = pad.left + i * slot + (slot - barW) / 2;
      const y    = pad.top + plotH - barH;
      ctx.fillStyle = color;
      ctx.fillRect(x, y, barW, barH);
    });
  }

  function init() {
    const chartAccent = getComputedStyle(document.documentElement).getPropertyValue('--chart-accent').trim();
    drawBar('revenue-chart', revData, chartAccent, 'No completed payments in the last 30 days');
    drawBar('collections-chart', colData, chartAccent, 'No collections recorded in the last 30 days');
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
  window.addEventListener('resize', init);
})();
</script>
