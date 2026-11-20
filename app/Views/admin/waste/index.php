<?php $currency = $tenant?->currencyCode() ?? 'KES'; ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.waste_records') ?></h2>
    <div class="flex gap-2">
      <a href="/waste/manifests" class="btn-secondary text-sm"><?= ui_icon('alert') ?> <?= t('common.auto.manifests') ?></a>
      <?php if ($gate?->allows('waste.manage')): ?>
        <a href="/waste/create" class="btn-primary text-sm">+ Record trip</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Tonnage summary -->
  <?php if (!empty($summary)): ?>
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
      <?php foreach ($summary as $s): ?>
        <div class="card text-center">
          <span style="color:<?= e($s['color'] ?? 'var(--sidebar-active-bg)') ?>" class="text-2xl" aria-hidden="true">●</span>
          <p class="font-bold text-brand-800 text-lg mt-1"><?= number_format((float)$s['tonnes'], 2) ?> t</p>
          <p class="text-xs text-muted"><?= e($s['name']) ?></p>
          <?php if ($s['co2e_tonnes'] > 0): ?>
            <p class="text-xs text-green-700 mt-0.5">-<?= number_format((float)$s['co2e_tonnes'],2) ?> t CO₂e</p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label for="from" class="form-label">From</label>
      <input type="date" id="from" name="from" value="<?= e($filters['from'] ?? date('Y-m-01')) ?>" class="form-input">
    </div>
    <div>
      <label for="to" class="form-label">To</label>
      <input type="date" id="to" name="to" value="<?= e($filters['to'] ?? date('Y-m-d')) ?>" class="form-input">
    </div>
    <div>
      <label for="cat" class="form-label">Category</label>
      <select id="cat" name="category_id" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= ($filters['category_id']??'') == $c['id'] ? 'selected' : '' ?>>
            <?= e($c['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <a href="/waste" class="btn-secondary"><?= te('action.cancel') ?></a>
  </form>

  <!-- Table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('trash', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr><th>Date</th><th>Category</th><th>Weight (kg)</th><th>Facility</th><th>Vehicle</th><th>Driver</th><th>CO₂e diverted</th><th>Source</th></tr>
        </thead>
        <tbody>
          <?php foreach ($result['data'] as $r): ?>
            <tr>
              <td class="text-sm font-mono"><?= e(substr($r['trip_date'],0,10)) ?></td>
              <td>
                <span class="inline-flex items-center gap-1 text-sm">
                  <span style="color:<?= e($r['category_color']??'var(--text-muted)') ?>" aria-hidden="true">●</span>
                  <?= e($r['category_name'] ?? '-') ?>
                </span>
              </td>
              <td class="font-mono text-sm"><?= $r['weight_kg'] ? number_format((float)$r['weight_kg'],1) : '-' ?></td>
              <td class="text-sm"><?= e($r['facility_name'] ?? '-') ?></td>
              <td class="font-mono text-xs"><?= e($r['vehicle_reg'] ?? '-') ?></td>
              <td class="text-sm"><?= e($r['driver_name'] ?? '-') ?></td>
              <td class="text-sm text-green-700"><?= $r['co2e_diverted_kg'] ? '-'.number_format((float)$r['co2e_diverted_kg'],2).' kg' : '-' ?></td>
              <td class="text-xs"><span class="badge badge-neutral"><?= e(ucfirst($r['weight_source']??$r['source'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
