<?php /* County monthly compliance report */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3"><a href="/county/dashboard" class="text-muted hover:text-base">← County</a><h2 class="text-xl font-bold text-brand-800">Compliance Report - <?= e($month) ?></h2></div>
    <form method="GET" class="flex gap-2 items-center">
      <input type="month" name="month" value="<?= e($month) ?>" class="form-input">
      <button type="submit" class="btn-primary text-sm">Go</button>
    </form>
  </div>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?><div class="p-8 text-center text-muted">No data for this period.</div><?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Operator</th><th class="text-center"><?= t('common.auto.customers') ?></th><th class="text-center"><?= t('common.auto.tasks_done') ?></th><th class="text-center">Missed</th><th class="text-end">Waste (kg)</th><th class="text-end">Levy</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="font-medium"><?= e($r['operator_name']) ?></td>
              <td class="text-center text-sm"><?= number_format((int)$r['customers']) ?></td>
              <td class="text-center text-sm text-green-700"><?= number_format((int)$r['completed_tasks']) ?></td>
              <td class="text-center text-sm text-red-600"><?= number_format((int)$r['missed_tasks']) ?></td>
              <td class="text-end text-sm"><?= number_format((float)$r['waste_kg'],1) ?></td>
              <td class="text-end text-sm font-medium"><?= format_money((int)$r['levy_minor'],$currency) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
