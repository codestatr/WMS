<?php /* Waste summary report */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3"><a href="/reports" class="text-muted hover:text-base">← Reports</a><h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.waste_tonnage') ?></h2></div>
    <div class="flex gap-2"><a href="/reports/waste?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=csv" class="btn-secondary text-sm">CSV</a><a href="/reports/waste?from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&export=pdf" class="btn-secondary text-sm">PDF</a></div>
  </div>

  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div><label class="form-label">From</label><input type="date" name="from" value="<?= e($from) ?>" class="form-input"></div>
    <div><label class="form-label">To</label><input type="date" name="to" value="<?= e($to) ?>" class="form-input"></div>
    <button type="submit" class="btn-primary">Apply</button>
  </form>

  <!-- Totals -->
  <div class="grid grid-cols-3 gap-3">
    <div class="card text-center"><p class="text-xl font-bold text-brand-800"><?= number_format((float)$totalKg, 1) ?> kg</p><p class="text-xs text-muted"><?= t('common.auto.total_weight') ?></p></div>
    <div class="card text-center"><p class="text-xl font-bold text-brand-800"><?= number_format((float)$totalKg / 1000, 3) ?> t</p><p class="text-xs text-muted">Tonnes</p></div>
    <div class="card text-center"><p class="text-xl font-bold text-brand-800"><?= format_money((int)$totalLevy,$currency) ?></p><p class="text-xs text-muted"><?= t('common.auto.total_levy') ?></p></div>
  </div>

  <!-- By category -->
  <div class="card p-0 overflow-x-auto">
    <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('common.auto.by_category') ?></div>
    <?php if (empty($byCategory)): ?>
      <div class="p-6 text-center text-muted">No waste records for this period.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Category</th><th class="text-center">Records</th><th class="text-end">Weight (kg)</th><th class="text-end">% of Total</th><th class="text-end">Levy</th></tr></thead>
        <tbody>
          <?php foreach ($byCategory as $c): ?>
            <tr>
              <td class="flex items-center gap-2">
                <?php if ($c['color_hex']): ?><span class="inline-block w-3 h-3 rounded-sm flex-shrink-0" style="background-color:<?= e($c['color_hex']) ?>"></span><?php endif; ?>
                <?= e($c['category'] ?? 'Unclassified') ?>
              </td>
              <td class="text-center text-sm"><?= number_format((int)$c['record_count']) ?></td>
              <td class="text-end font-medium"><?= number_format((float)$c['total_kg'],1) ?></td>
              <td class="text-end text-sm text-muted">
                <?= $totalKg > 0 ? round((float)$c['total_kg'] / $totalKg * 100, 1) : 0 ?>%
              </td>
              <td class="text-end text-sm"><?= $c['levy_minor'] ? format_money((int)$c['levy_minor'],$currency) : '-' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <!-- Monthly trend -->
  <?php if (!empty($byMonth)): ?>
    <div class="card space-y-2">
      <h3 class="font-semibold text-sm"><?= t('common.auto.monthly_trend') ?></h3>
      <?php $maxMonth = max(array_column($byMonth,'total_kg') ?: [1]); ?>
      <?php foreach ($byMonth as $m): ?>
        <div>
          <div class="flex justify-between text-xs mb-0.5"><span><?= e($m['month']) ?></span><span class="font-medium"><?= number_format((float)$m['total_kg'],1) ?> kg</span></div>
          <div class="w-full bg-gray-100 rounded-sm h-2">
            <div class="bg-brand-600 h-2 rounded-sm" style="width:<?= $maxMonth>0?round((float)$m['total_kg']/$maxMonth*100):0 ?>%"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
