<?php /* County - operators list */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3"><a href="/county/dashboard" class="text-muted hover:text-base">← County</a><h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.operators') ?></h2></div>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($operators)): ?><div class="p-8 text-center text-muted">No operators found.</div><?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Name</th><th>Slug</th><th class="text-center"><?= t('common.auto.customers') ?></th><th class="text-center"><?= t('common.auto.active_subs') ?></th><th class="text-end">Revenue (month)</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($operators as $op): ?>
            <tr>
              <td class="font-medium"><?= e($op['name']) ?></td>
              <td class="font-mono text-xs text-muted"><?= e($op['slug']) ?></td>
              <td class="text-center"><?= number_format((int)($op['customer_count']??0)) ?></td>
              <td class="text-center"><?= number_format((int)($op['active_subs']??0)) ?></td>
              <td class="text-end font-medium"><?= format_money((int)($op['month_revenue']??0),$op['currency_code']??$currency) ?></td>
              <td><span class="badge <?= $op['status']==='active'?'badge-success':'badge-warning' ?> text-xs"><?= e(ucfirst($op['status'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
