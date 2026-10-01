<?php /* Routes list */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.routes') ?></h2>
    <?php if ($gate?->allows('routes.manage')): ?>
      <a href="/routes/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
    <?php endif; ?>
  </div>
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-40">
      <label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($query) ?>" class="form-input">
    </div>
    <div>
      <label for="zone_id" class="form-label">Zone</label>
      <select id="zone_id" name="zone_id" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($zones as $z): ?>
          <option value="<?= (int)$z['id'] ?>" <?= $zoneId === (int)$z['id'] ? 'selected' : '' ?>><?= e($z['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if ($query || $zoneId): ?><a href="/routes" class="btn-secondary"><?= te('action.cancel') ?></a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($routes)): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('map', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Route</th><th>Zone</th><th>Vehicle</th><th>Driver</th><th>Stops</th><th>Est. km</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($routes as $r): ?>
            <tr>
              <td class="font-medium"><a href="/routes/<?= (int)$r['id'] ?>" class="text-link hover:underline"><?= e($r['name']) ?></a></td>
              <td>
                <span class="inline-flex items-center gap-1 text-sm">
                  <span style="background:<?= e($r['zone_color'] ?? 'var(--text-muted)') ?>" class="w-3 h-3 rounded-full inline-block" aria-hidden="true"></span>
                  <?= e($r['zone_name'] ?? '-') ?>
                </span>
              </td>
              <td class="font-mono text-sm"><?= e($r['vehicle_reg'] ?? '-') ?></td>
              <td class="text-sm"><?= e($r['driver_name'] ?? '-') ?></td>
              <td class="text-center"><?= (int)$r['stop_count'] ?></td>
              <td class="text-sm"><?= $r['estimated_distance_km'] ? number_format((float)$r['estimated_distance_km'], 1) : '-' ?></td>
              <td class="text-end whitespace-nowrap">
                <?php if ($gate?->allows('routes.manage')): ?>
                  <a href="/routes/<?= (int)$r['id'] ?>/edit" class="text-sm text-link hover:underline me-3"><?= te('action.edit') ?></a>
                  <form method="POST" action="/routes/<?= (int)$r['id'] ?>" class="inline">
                    <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
                    <button type="submit" class="text-sm text-red-600 hover:underline" data-confirm="<?= te('general.confirm_delete') ?>"><?= te('action.delete') ?></button>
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
