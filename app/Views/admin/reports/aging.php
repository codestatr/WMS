<?php /* Accounts-receivable aging */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3"><a href="/reports" class="text-muted hover:text-base">← Reports</a><h2 class="text-xl font-bold text-brand-800">Customer Aging - <?= e($asOf) ?></h2></div>
    <div class="flex gap-2"><a href="/reports/aging?export=csv" class="btn-secondary text-sm">CSV</a><a href="/reports/aging?export=pdf" class="btn-secondary text-sm">PDF</a></div>
  </div>

  <!-- Totals strip -->
  <div class="grid grid-cols-3 md:grid-cols-6 gap-3">
    <?php foreach ([
      ['Current',  'current_minor',     'text-green-700'],
      ['1–30 d',   'days_1_30',         'text-yellow-600'],
      ['31–60 d',  'days_31_60',        'text-orange-600'],
      ['61–90 d',  'days_61_90',        'text-red-500'],
      ['90+ d',    'days_90_plus',      'text-red-700'],
      ['Total',    'total_outstanding', 'text-brand-800'],
    ] as [$lbl,$key,$cls]): ?>
      <div class="card text-center">
        <p class="text-lg font-bold <?= $cls ?>"><?= format_money((int)($totals[$key]??0),$currency) ?></p>
        <p class="text-xs text-muted"><?= $lbl ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('check', 'ui-icon text-4xl') ?><p class="mt-2">No outstanding balances.</p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr><th>Customer</th><th>Type</th><th class="text-end">Current</th><th class="text-end">1–30</th><th class="text-end">31–60</th><th class="text-end">61–90</th><th class="text-end">90+</th><th class="text-end">Total</th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="font-medium text-sm"><?= e($r['name']) ?></td>
              <td class="text-xs text-muted"><?= e(ucfirst($r['type'])) ?></td>
              <?php foreach (['current_minor','days_1_30','days_31_60','days_61_90','days_90_plus','total_outstanding'] as $i => $key): ?>
                <td class="text-end text-sm <?= $i>0&&(int)$r[$key]>0?'text-red-600':'' ?>"><?= (int)$r[$key]>0?format_money((int)$r[$key],$currency):'-' ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
