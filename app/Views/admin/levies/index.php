<?php /* County Levies - rules + this-month summary */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.county_levies') ?></h2>
    <a href="/levies/report" class="btn-secondary text-sm"><?= ui_icon('chart') ?> <?= t('common.auto.monthly_report') ?></a>
  </div>

  <!-- This month summary -->
  <div class="grid grid-cols-3 gap-3">
    <div class="card text-center">
      <p class="text-xl font-bold text-brand-800"><?= number_format((float)($monthSummary['total_kg'] ?? 0), 1) ?> kg</p>
      <p class="text-xs text-muted"><?= t('common.auto.waste_this_month') ?></p>
    </div>
    <div class="card text-center col-span-2">
      <p class="text-xl font-bold text-brand-800"><?= format_money((int)($monthSummary['total_levy_minor'] ?? 0), $currency) ?></p>
      <p class="text-xs text-muted"><?= t('common.auto.levy_this_month') ?></p>
    </div>
  </div>

  <!-- Add rule form -->
  <?php if ($gate?->allows('levies.manage')): ?>
    <div class="card">
      <h3 class="font-semibold text-sm mb-3"><?= t('common.auto.add_levy_rule') ?></h3>
      <form method="POST" action="/levies" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <div>
          <label class="form-label text-xs">Type</label>
          <select name="levy_type" class="form-input">
            <option value="flat_per_tonne"><?= t('common.auto.flat_per_tonne') ?></option>
            <option value="per_category"><?= t('common.auto.per_waste_category') ?></option>
            <option value="per_facility"><?= t('common.auto.per_disposal_facility') ?></option>
          </select>
        </div>
        <div>
          <label class="form-label text-xs">Rate (<?= e($currency) ?> / tonne)</label>
          <input type="number" name="rate_per_tonne" step="0.01" min="0.01" class="form-input" required>
        </div>
        <div>
          <label class="form-label text-xs"><?= t('common.auto.effective_from') ?></label>
          <input type="date" name="effective_from" value="<?= date('Y-m-01') ?>" class="form-input">
        </div>
        <div>
          <label class="form-label text-xs">Effective To (blank = indefinite)</label>
          <input type="date" name="effective_to" class="form-input">
        </div>
        <div class="col-span-2">
          <label class="form-label text-xs"><?= t('common.auto.description') ?></label>
          <input type="text" name="description" class="form-input" maxlength="300" placeholder="e.g. Nairobi County waste levy 2025">
        </div>
        <div class="flex items-end gap-2 col-span-2">
          <label class="flex items-center gap-1 text-sm cursor-pointer">
            <input type="checkbox" name="is_active" value="1" checked> Active
          </label>
          <button type="submit" class="btn-primary text-sm ms-auto">Add Rule</button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <!-- Rules table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rules)): ?>
      <div class="p-8 text-center text-muted">No levy rules defined.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Type</th><th>Category</th><th class="text-end">Rate / tonne</th><th><?= t('common.auto.effective') ?></th><th>Active</th><th><span class="sr-only">Delete</span></th></tr></thead>
        <tbody>
          <?php foreach ($rules as $r): ?>
            <tr>
              <td class="text-sm"><?= e(ucwords(str_replace('_',' ',$r['levy_type']))) ?></td>
              <td class="text-sm text-muted"><?= e($r['category_name'] ?? 'All categories') ?></td>
              <td class="text-end font-medium">
                <?= format_money((int)round($r['rate_minor_per_kg'] * 1000), $currency) ?>
              </td>
              <td class="text-xs text-muted">
                <?= e(substr($r['effective_from'],0,10)) ?>
                <?= $r['effective_to'] ? ' → '.e(substr($r['effective_to'],0,10)) : ' → ∞' ?>
              </td>
              <td><span class="badge <?= $r['is_active']?'badge-success':'badge-neutral' ?> text-xs"><?= $r['is_active']?'Active':'Off' ?></span></td>
              <td class="text-end">
                <?php if ($gate?->allows('levies.manage')): ?>
                  <form method="POST" action="/levies/<?= (int)$r['id'] ?>/delete" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-red-600 hover:underline" data-confirm="Delete this rule?">Del</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
