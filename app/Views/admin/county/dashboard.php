<?php /* County dashboard - aggregate across operators */ ?>
<div class="space-y-5">
  <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.county_dashboard') ?></h2>
  <div class="flex gap-2 flex-wrap text-sm">
    <a href="/county/operators"  class="btn-secondary text-sm"><?= t('common.auto.operators') ?></a>
    <a href="/county/compliance" class="btn-secondary text-sm"><?= t('common.auto.compliance_report') ?></a>
  </div>

  <div class="card">
    <div class="flex items-center justify-between flex-wrap gap-3 mb-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.compliance_overview') ?></h3>
      <span class="text-xs text-muted"><?= count($operators ?? []) ?> <?= t('common.auto.active_operators') ?></span>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted"><?= t('common.auto.active_operators') ?></p>
        <p class="text-xl font-bold text-brand-800"><?= count($operators ?? []) ?></p>
      </div>
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted"><?= t('common.auto.customers') ?></p>
        <p class="text-xl font-bold text-green-700"><?= number_format((int)($kpis['total_customers'] ?? 0)) ?></p>
      </div>
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted"><?= t('common.auto.waste_this_month') ?></p>
        <p class="text-xl font-bold text-brand-800"><?= number_format((float)($kpis['waste_month_kg'] ?? 0), 1) ?> kg</p>
      </div>
      <div class="border border-surface rounded-lg p-3">
        <p class="text-xs text-muted"><?= t('common.auto.expiring_permits') ?></p>
        <p class="text-xl font-bold text-orange-600"><?= count($permits ?? []) ?></p>
      </div>
    </div>
  </div>

  <?php if (empty($operators)): ?>
    <div class="card p-10 text-center text-muted"><p>No operators found in this county. Check tenant admin_area_id configuration.</p></div>
  <?php else: ?>
    <!-- KPI strip -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
      <?php foreach ([
        ['Customers',        number_format((int)($kpis['total_customers']??0)),     'text-brand-800'],
        ['Active Subs',      number_format((int)($kpis['active_subs']??0)),         'text-green-700'],
        ['Revenue (month)',  isset($currency) ? format_money((int)($kpis['revenue_month']??0),$currency) : number_format((int)($kpis['revenue_month']??0)), 'text-brand-800'],
        ['Collections Today',number_format((int)($kpis['collections_today']??0)),   'text-blue-700'],
        ['Waste (month)',    number_format((float)($kpis['waste_month_kg']??0),1).' kg','text-brand-800'],
      ] as [$lbl,$val,$cls]): ?>
        <div class="card text-center"><p class="text-xl font-bold <?= $cls ?>"><?= $val ?></p><p class="text-xs text-muted"><?= $lbl ?></p></div>
      <?php endforeach; ?>
    </div>

    <!-- Waste by operator -->
    <?php if (!empty($waste)): ?>
      <div class="card space-y-2">
        <h3 class="font-semibold text-sm"><?= t('common.auto.waste_this_month_by_operator') ?></h3>
        <?php $maxKg = max(array_column($waste,'kg') ?: [1]); ?>
        <?php foreach ($waste as $w): ?>
          <div>
            <div class="flex justify-between text-xs mb-0.5">
              <span><?= e($w['operator_name']) ?></span>
              <span class="font-medium"><?= number_format((float)$w['kg'],1) ?> kg</span>
            </div>
            <div class="w-full bg-gray-100 rounded-sm h-2">
              <div class="bg-brand-800 h-2 rounded-sm" style="width:<?= $maxKg>0?round((float)$w['kg']/$maxKg*100):0 ?>%"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <!-- Expiring permits -->
    <?php if (!empty($permits)): ?>
      <div class="card">
        <h3 class="font-semibold text-sm text-orange-700 mb-3"><?= ui_icon('alert') ?> <?= t('common.auto.expiring_permits') ?></h3>
        <table class="table-brand">
          <thead><tr><th>Operator</th><th><?= t('common.auto.permit_type') ?></th><th>Number</th><th>Holder</th><th>Expires</th></tr></thead>
          <tbody>
            <?php foreach ($permits as $p): ?>
              <tr>
                <td class="text-xs text-muted"><?= e($p['operator_name']) ?></td>
                <td class="text-sm"><?= e($p['permit_type']) ?></td>
                <td class="font-mono text-xs"><?= e($p['permit_number']) ?></td>
                <td class="text-sm text-muted"><?= e($p['holder_name']??'-') ?></td>
                <td class="text-sm font-medium text-orange-600"><?= e(substr($p['expiry_date'],0,10)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
