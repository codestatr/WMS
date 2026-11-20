<?php /* Collection performance report */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3"><a href="/reports" class="text-muted hover:text-base">← Reports</a><h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.collection_performance') ?></h2></div>
    <div class="flex gap-2"><a href="/reports/collections?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=csv" class="btn-secondary text-sm">CSV</a><a href="/reports/collections?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=pdf" class="btn-secondary text-sm">PDF</a></div>
  </div>

  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div><label class="form-label">From</label><input type="date" name="from" value="<?= e($from) ?>" class="form-input"></div>
    <div><label class="form-label">To</label><input type="date" name="to" value="<?= e($to) ?>" class="form-input"></div>
    <button type="submit" class="btn-primary">Apply</button>
  </form>

  <!-- By route -->
  <div class="card p-0 overflow-x-auto">
    <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('common.auto.performance_by_route') ?></div>
    <?php if (empty($byRoute)): ?>
      <div class="p-6 text-center text-muted">No data for this period.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Route</th><th>Zone</th><th class="text-center">Total</th><th class="text-center">Done</th><th class="text-center">Missed</th><th class="text-center">Skipped</th><th class="text-end">Rate</th></tr></thead>
        <tbody>
          <?php foreach ($byRoute as $r): ?>
            <?php $rate=(float)($r['completion_rate']??0); ?>
            <tr>
              <td class="font-medium text-sm"><?= e($r['route_name']) ?></td>
              <td class="text-xs text-muted"><?= e($r['zone_name']??'-') ?></td>
              <td class="text-center text-sm"><?= (int)$r['total_tasks'] ?></td>
              <td class="text-center text-sm text-green-700"><?= (int)$r['completed'] ?></td>
              <td class="text-center text-sm text-red-600"><?= (int)$r['missed'] ?></td>
              <td class="text-center text-sm text-muted"><?= (int)$r['skipped'] ?></td>
              <td class="text-end">
                <div class="flex items-center justify-end gap-2">
                  <div class="w-16 bg-gray-100 rounded-sm h-1.5">
                    <div class="<?= $rate>=80?'bg-green-500':($rate>=60?'bg-yellow-400':'bg-red-400') ?> h-1.5 rounded-sm"
                         style="width:<?= min(100,$rate) ?>%"></div>
                  </div>
                  <span class="text-sm font-medium <?= $rate>=80?'text-green-700':($rate>=60?'text-yellow-600':'text-red-600') ?>"><?= $rate ?>%</span>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <!-- Daily summary -->
  <?php if (!empty($byDay)): ?>
    <div class="card p-0 overflow-x-auto">
      <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('common.auto.daily_summary') ?></div>
      <table class="table-brand">
        <thead><tr><th>Date</th><th class="text-center">Total</th><th class="text-center"><?= t('common.auto.completed') ?></th><th class="text-center">Missed</th></tr></thead>
        <tbody>
          <?php foreach ($byDay as $d): ?>
            <tr>
              <td class="text-sm"><?= e(substr($d['date'],0,10)) ?></td>
              <td class="text-center text-sm"><?= (int)$d['total'] ?></td>
              <td class="text-center text-sm text-green-700"><?= (int)$d['completed'] ?></td>
              <td class="text-center text-sm text-red-600"><?= (int)$d['missed'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
