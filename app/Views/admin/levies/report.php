<?php /* Monthly levy report */ ?>
<div class="space-y-5">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3">
      <a href="/levies" class="text-muted hover:text-base">← Levy Rules</a>
      <h2 class="text-xl font-bold text-brand-800">Levy Report - <?= e($month) ?></h2>
    </div>
    <div class="flex gap-3 items-center">
      <form method="GET" class="flex gap-2 items-center">
        <input type="month" name="month" value="<?= e($month) ?>" class="form-input">
        <button type="submit" class="btn-secondary text-sm">Go</button>
      </form>
      <?php if ($gate?->allows('levies.manage')): ?>
        <form method="POST" action="/levies/recalculate">
          <?= csrf_field() ?>
          <input type="hidden" name="month" value="<?= e($month) ?>">
          <button class="btn-warning text-sm"
                  data-confirm="Recalculate levies for all waste records in <?= e($month) ?>?">
            <?= ui_icon('refresh') ?> Recalculate
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Totals -->
  <div class="grid grid-cols-3 gap-3">
    <div class="card text-center">
      <p class="text-xl font-bold text-brand-800"><?= number_format((float)($totals['total_kg'] ?? 0), 1) ?> kg</p>
      <p class="text-xs text-muted"><?= t('common.auto.total_waste') ?></p>
    </div>
    <div class="card text-center">
      <p class="text-xl font-bold text-brand-800"><?= format_money((int)($totals['levy_minor'] ?? 0), $currency) ?></p>
      <p class="text-xs text-muted"><?= t('common.auto.total_levy') ?></p>
    </div>
    <div class="card text-center">
      <p class="text-xl font-bold text-brand-800"><?= number_format((int)($totals['records'] ?? 0)) ?></p>
      <p class="text-xs text-muted"><?= t('common.auto.waste_records') ?></p>
    </div>
  </div>

  <!-- By category -->
  <div class="card p-0 overflow-x-auto">
    <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('common.auto.by_waste_category') ?></div>
    <?php if (empty($rows)): ?>
      <div class="p-6 text-center text-muted">No waste records for this period.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Category</th><th class="text-end">Weight (kg)</th><th class="text-end">Records</th><th class="text-end">Levy</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= e($r['category_name'] ?? 'Unclassified') ?></td>
              <td class="text-end text-sm"><?= number_format((float)$r['total_kg'], 1) ?></td>
              <td class="text-end text-sm"><?= number_format((int)$r['record_count']) ?></td>
              <td class="text-end font-medium"><?= format_money((int)$r['levy_minor'], $currency) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot class="font-bold bg-surface-tint">
          <tr><td>Total</td><td class="text-end"><?= number_format((float)$totals['total_kg'],1) ?></td><td class="text-end"><?= number_format((int)$totals['records']) ?></td><td class="text-end"><?= format_money((int)$totals['levy_minor'],$currency) ?></td></tr>
        </tfoot>
      </table>
    <?php endif; ?>
  </div>

  <!-- By facility -->
  <?php if (!empty($byFacility)): ?>
    <div class="card p-0 overflow-x-auto">
      <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('common.auto.by_disposal_facility') ?></div>
      <table class="table-brand">
        <thead><tr><th>Facility</th><th class="text-end">Weight (kg)</th><th class="text-end">Levy</th></tr></thead>
        <tbody>
          <?php foreach ($byFacility as $r): ?>
            <tr>
              <td><?= e($r['facility_name']) ?></td>
              <td class="text-end text-sm"><?= number_format((float)$r['total_kg'],1) ?></td>
              <td class="text-end font-medium"><?= format_money((int)$r['levy_minor'],$currency) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
