<?php /* Zone detail */ ?>
<div class="max-w-3xl space-y-6">
  <div class="flex items-start justify-between gap-4 flex-wrap">
    <div>
      <nav class="text-sm text-muted mb-1"><a href="/zones" class="hover:text-primary">Zones</a> / <span><?= e($zone['name']) ?></span></nav>
      <h2 class="text-xl font-bold text-brand-800 flex items-center gap-2">
        <span style="background:<?= e($zone['color'] ?? 'var(--sidebar-active-bg)') ?>" class="w-4 h-4 rounded-full inline-block" aria-hidden="true"></span>
        <?= e($zone['name']) ?>
      </h2>
    </div>
    <?php if ($gate?->allows('routes.manage')): ?>
      <div class="flex gap-2">
        <a href="/zones/<?= (int)$zone['id'] ?>/edit" class="btn-secondary text-sm"><?= te('action.edit') ?></a>
      </div>
    <?php endif; ?>
  </div>
  <?php if ($zone['area_list']): ?>
    <div class="panel-tint text-sm"><strong>Areas:</strong> <?= e($zone['area_list']) ?></div>
  <?php endif; ?>
  <div class="card p-0">
    <div class="px-4 py-3 border-b border-surface flex items-center justify-between">
      <h3 class="font-semibold">Routes (<?= count($routes) ?>)</h3>
      <?php if ($gate?->allows('routes.manage')): ?>
        <a href="/routes/create?zone_id=<?= (int)$zone['id'] ?>" class="btn-primary text-sm">+ Add Route</a>
      <?php endif; ?>
    </div>
    <?php if (empty($routes)): ?>
      <p class="px-4 py-6 text-muted text-center"><?= te('general.no_results') ?></p>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Route</th><th>Vehicle</th><th>Driver</th><th>Stops</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($routes as $r): ?>
            <tr>
              <td><a href="/routes/<?= (int)$r['id'] ?>" class="text-link hover:underline font-medium"><?= e($r['name']) ?></a></td>
              <td class="text-sm font-mono"><?= e($r['vehicle_reg'] ?? '-') ?></td>
              <td class="text-sm"><?= e($r['driver_name'] ?? '-') ?></td>
              <td class="text-center">-</td>
              <td class="text-end"><a href="/routes/<?= (int)$r['id'] ?>/edit" class="text-sm text-link hover:underline"><?= te('action.edit') ?></a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
