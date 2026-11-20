<?php /* Revenue report */ ?>
<div class="space-y-5">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3"><a href="/reports" class="text-muted hover:text-base">← Reports</a><h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.revenue_report') ?></h2></div>
    <div class="flex gap-2"><a href="/reports/revenue?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=csv" class="btn-secondary text-sm">CSV</a><a href="/reports/revenue?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=pdf" class="btn-secondary text-sm">PDF</a></div>
  </div>

  <!-- Date picker -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div><label class="form-label">From</label><input type="date" name="from" value="<?= e($from) ?>" class="form-input"></div>
    <div><label class="form-label">To</label><input type="date" name="to" value="<?= e($to) ?>" class="form-input"></div>
    <button type="submit" class="btn-primary">Apply</button>
  </form>

  <!-- Monthly bars -->
  <?php if (!empty($byMonth)): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.monthly_revenue') ?></h3>
      <?php $maxMonth = max(array_column($byMonth,'collected_minor') ?: [1]); ?>
      <?php foreach ($byMonth as $m): ?>
        <div>
          <div class="flex justify-between text-xs mb-0.5">
            <span><?= e($m['month']) ?></span>
            <span class="font-medium"><?= format_money((int)$m['collected_minor'],$currency) ?></span>
          </div>
          <div class="w-full bg-gray-100 rounded-sm h-2">
            <div class="bg-brand-800 h-2 rounded-sm" style="width:<?= $maxMonth>0?round((int)$m['collected_minor']/$maxMonth*100):0 ?>%"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <!-- By plan -->
  <?php if (!empty($byPlan)): ?>
    <div class="card p-0 overflow-x-auto">
      <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('common.auto.revenue_by_plan') ?></div>
      <table class="table-brand">
        <thead><tr><th>Plan</th><th>Cycle</th><th class="text-center"><?= t('common.auto.subscribers') ?></th><th class="text-end"><?= t('common.auto.collected') ?></th></tr></thead>
        <tbody>
          <?php foreach ($byPlan as $p): ?>
            <tr>
              <td class="font-medium"><?= e($p['plan_name']) ?></td>
              <td class="text-sm text-muted"><?= e(ucfirst($p['billing_cycle'])) ?></td>
              <td class="text-center text-sm"><?= number_format((int)$p['subscriber_count']) ?></td>
              <td class="text-end font-medium"><?= format_money((int)$p['collected_minor'],$currency) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <!-- By customer -->
  <div class="card p-0 overflow-x-auto">
    <div class="px-4 py-3 border-b border-surface font-semibold text-sm">Revenue by Customer (top 30)</div>
    <?php if (empty($byCustomer)): ?>
      <div class="p-6 text-center text-muted">No payments in this period.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Customer</th><th>Type</th><th class="text-end">Paid</th><th class="text-end"><?= t('common.auto.outstanding') ?></th></tr></thead>
        <tbody>
          <?php foreach ($byCustomer as $c): ?>
            <tr>
              <td class="font-medium text-sm"><?= e($c['name']) ?></td>
              <td class="text-xs text-muted"><?= e(ucfirst($c['type'])) ?></td>
              <td class="text-end font-medium"><?= format_money((int)$c['paid_minor'],$currency) ?></td>
              <td class="text-end <?= (int)$c['outstanding_minor']>0?'text-red-600':'' ?>"><?= format_money((int)$c['outstanding_minor'],$currency) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
