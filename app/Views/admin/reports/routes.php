<?php /* Route efficiency report */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3"><a href="/reports" class="text-muted hover:text-base">← Reports</a><h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.route_efficiency') ?></h2></div>
    <div class="flex gap-2"><a href="/reports/routes?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=csv" class="btn-secondary text-sm">CSV</a><a href="/reports/routes?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=pdf" class="btn-secondary text-sm">PDF</a></div>
  </div>

  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div><label class="form-label">From</label><input type="date" name="from" value="<?= e($from) ?>" class="form-input"></div>
    <div><label class="form-label">To</label><input type="date" name="to" value="<?= e($to) ?>" class="form-input"></div>
    <button type="submit" class="btn-primary">Apply</button>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted">No route data for this period.</div>
    <?php else: ?>
      <?php
      $avgRate = count($rows) > 0 ? round(array_sum(array_column($rows,'completion_rate')) / count($rows), 1) : 0;
      $totalTasks = array_sum(array_column($rows,'total_tasks'));
      $totalDone  = array_sum(array_column($rows,'completed'));
      ?>
      <div class="px-4 py-3 border-b border-surface flex gap-6 text-sm flex-wrap">
        <span>Routes: <strong><?= count($rows) ?></strong></span>
        <span>Tasks: <strong><?= number_format($totalTasks) ?></strong></span>
        <span>Completed: <strong><?= number_format($totalDone) ?></strong></span>
        <span>Avg rate: <strong class="<?= $avgRate>=80?'text-green-700':($avgRate>=60?'text-yellow-600':'text-red-600') ?>"><?= $avgRate ?>%</strong></span>
      </div>
      <table class="table-brand">
        <thead><tr><th>Route</th><th>Zone</th><th class="text-center">Tasks</th><th class="text-center">Done</th><th class="text-center">Missed</th><th class="text-end">Rate</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <?php $rate = (float)($r['completion_rate']??0); ?>
            <tr>
              <td class="font-medium text-sm"><?= e($r['route_name']) ?></td>
              <td class="text-xs text-muted"><?= e($r['zone_name']??'-') ?></td>
              <td class="text-center text-sm"><?= (int)$r['total_tasks'] ?></td>
              <td class="text-center text-sm text-green-700"><?= (int)$r['completed'] ?></td>
              <td class="text-center text-sm text-red-600"><?= (int)$r['missed'] ?></td>
              <td class="text-end">
                <span class="font-medium <?= $rate>=80?'text-green-700':($rate>=60?'text-yellow-600':'text-red-600') ?>">
                  <?= $rate ?>%
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
