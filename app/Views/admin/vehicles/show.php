<?php $currency = $tenant?->currencyCode() ?? 'KES'; ?>
<div class="max-w-3xl space-y-6">
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div>
      <nav class="text-sm text-muted mb-1"><a href="/vehicles" class="hover:text-primary">Vehicles</a> / <span><?= e($vehicle['registration']) ?></span></nav>
      <h2 class="text-xl font-bold text-brand-800 font-mono"><?= e($vehicle['registration']) ?></h2>
    </div>
    <?php if ($gate?->allows('vehicles.manage')): ?>
      <a href="/vehicles/<?= (int)$vehicle['id'] ?>/edit" class="btn-secondary text-sm"><?= te('action.edit') ?></a>
    <?php endif; ?>
  </div>

  <div class="card">
    <dl class="grid grid-cols-2 sm:grid-cols-3 gap-x-8 gap-y-3 text-sm">
      <?php foreach ([
        ['Type',$vehicle['type']],['Make',$vehicle['make']??'-'],['Model',$vehicle['model']??'-'],
        ['Year',$vehicle['year']??'-'],['Fuel',$vehicle['fuel_type']??'-'],['Status',ucfirst($vehicle['status'])],
        ['Capacity (kg)',$vehicle['capacity_kg']??'-'],['Capacity (m³)',$vehicle['capacity_m3']??'-'],
        ['Insurance Expires',substr($vehicle['insurance_expiry']??'-',0,10)],
        ['Inspection Expires',substr($vehicle['inspection_expiry']??'-',0,10)],
      ] as [$lbl,$val]):?>
        <div><dt class="text-muted"><?= e($lbl) ?></dt><dd class="font-medium"><?= e((string)$val) ?></dd></div>
      <?php endforeach; ?>
    </dl>
  </div>

  <!-- Maintenance log -->
  <div class="card p-0">
    <div class="flex items-center justify-between px-4 py-3 border-b border-surface">
      <h3 class="font-semibold"><?= t('common.auto.maintenance_log') ?></h3>
      <?php if ($gate?->allows('vehicles.manage')): ?>
        <button type="button" class="btn-secondary text-sm" onclick="document.getElementById('maint-form').classList.toggle('hidden')">+ Add</button>
      <?php endif; ?>
    </div>
    <form id="maint-form" method="POST" action="/vehicles/<?= (int)$vehicle['id'] ?>/maintenance" class="hidden p-4 border-b border-surface bg-surface-tint">
      <?= csrf_field() ?>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div><label class="form-label text-xs">Type *</label><input type="text" name="type" class="form-input" placeholder="Oil change" required></div>
        <div><label class="form-label text-xs">Performed *</label><input type="date" name="performed_at" value="<?= date('Y-m-d') ?>" class="form-input" required></div>
        <div><label class="form-label text-xs">Next Due</label><input type="date" name="next_due_at" class="form-input"></div>
        <div><label class="form-label text-xs">Odometer (km)</label><input type="number" name="odometer_km" min="0" class="form-input"></div>
        <div><label class="form-label text-xs">Cost (minor units)</label><input type="number" name="cost_minor" min="0" class="form-input"></div>
        <div><label class="form-label text-xs">Vendor</label><input type="text" name="vendor" class="form-input"></div>
        <div class="md:col-span-3"><label class="form-label text-xs"><?= t('common.auto.description') ?></label><textarea name="description" rows="1" class="form-input"></textarea></div>
      </div>
      <button type="submit" class="btn-primary text-sm mt-2"><?= te('action.save') ?></button>
    </form>
    <?php if (empty($maintenance)): ?>
      <p class="px-4 py-4 text-muted text-sm text-center"><?= te('general.no_results') ?></p>
    <?php else: ?>
      <table class="table-brand text-sm">
        <thead><tr><th>Type</th><th><?= t('common.auto.performed') ?></th><th>Next Due</th><th>Odometer</th><th>Cost</th><th>Vendor</th></tr></thead>
        <tbody>
          <?php foreach ($maintenance as $m): ?>
            <tr>
              <td class="font-medium"><?= e($m['type']) ?></td>
              <td><?= e(substr($m['performed_at'],0,10)) ?></td>
              <td><?= e(substr($m['next_due_at']??'-',0,10)) ?></td>
              <td><?= $m['odometer_km'] ? number_format((int)$m['odometer_km']).' km' : '-' ?></td>
              <td><?= $m['cost_minor'] ? format_money((int)$m['cost_minor'],$currency) : '-' ?></td>
              <td><?= e($m['vendor']??'-') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <!-- Fuel log -->
  <div class="card p-0">
    <div class="flex items-center justify-between px-4 py-3 border-b border-surface">
      <h3 class="font-semibold">Fuel Log</h3>
      <?php if ($gate?->allows('vehicles.manage')): ?>
        <button type="button" class="btn-secondary text-sm" onclick="document.getElementById('fuel-form').classList.toggle('hidden')">+ Add</button>
      <?php endif; ?>
    </div>
    <form id="fuel-form" method="POST" action="/vehicles/<?= (int)$vehicle['id'] ?>/fuel" class="hidden p-4 border-b border-surface bg-surface-tint">
      <?= csrf_field() ?>
      <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div><label class="form-label text-xs">Litres *</label><input type="number" name="litres" step="0.1" min="0" class="form-input" required></div>
        <div><label class="form-label text-xs">Cost (minor) *</label><input type="number" name="cost_minor" min="0" class="form-input" required></div>
        <div><label class="form-label text-xs">Date *</label><input type="date" name="fuelled_at" value="<?= date('Y-m-d') ?>" class="form-input" required></div>
        <div><label class="form-label text-xs">Odometer</label><input type="number" name="odometer_km" min="0" class="form-input"></div>
        <div><label class="form-label text-xs">Station</label><input type="text" name="station" class="form-input"></div>
      </div>
      <button type="submit" class="btn-primary text-sm mt-2"><?= te('action.save') ?></button>
    </form>
    <?php if (empty($fuel)): ?>
      <p class="px-4 py-4 text-muted text-sm text-center"><?= te('general.no_results') ?></p>
    <?php else: ?>
      <table class="table-brand text-sm">
        <thead><tr><th>Date</th><th>Litres</th><th>Cost</th><th>Odometer</th><th>Station</th><th>Driver</th></tr></thead>
        <tbody>
          <?php foreach ($fuel as $f): ?>
            <tr>
              <td><?= e(substr($f['fuelled_at'],0,10)) ?></td>
              <td><?= e(number_format((float)$f['litres'],1)) ?> L</td>
              <td><?= format_money((int)$f['cost_minor'],$currency) ?></td>
              <td><?= $f['odometer_km'] ? number_format((int)$f['odometer_km']).' km' : '-' ?></td>
              <td><?= e($f['station']??'-') ?></td>
              <td><?= e($f['driver_name']??'-') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
