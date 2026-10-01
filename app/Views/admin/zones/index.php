<?php /* Zones list */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800">Zones</h2>
    <?php if ($gate?->allows('routes.manage')): ?>
      <a href="/zones/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
    <?php endif; ?>
  </div>

  <form method="GET" class="card flex gap-3 items-end">
    <div class="flex-1 min-w-40">
      <label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($query) ?>" class="form-input">
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if ($query): ?><a href="/zones" class="btn-secondary"><?= te('action.cancel') ?></a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($zones)): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('map', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Name</th><th>Colour</th><th>Routes</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($zones as $z): ?>
            <tr>
              <td class="font-medium">
                <a href="/zones/<?= (int)$z['id'] ?>" class="text-link hover:underline"><?= e($z['name']) ?></a>
              </td>
              <td>
                <span class="inline-flex items-center gap-2">
                  <span style="background:<?= e($z['color'] ?? 'var(--sidebar-active-bg)') ?>" class="w-4 h-4 rounded-full inline-block" aria-hidden="true"></span>
                  <span class="font-mono text-xs"><?= e($z['color'] ?? '') ?></span>
                </span>
              </td>
              <td class="text-center"><?= (int)$z['route_count'] ?></td>
              <td><span class="badge <?= $z['is_active'] ? 'badge-success' : 'badge-neutral' ?>">
                <?= ui_icon($z['is_active'] ? 'check' : 'circle') ?>
                <?= $z['is_active'] ? te('status.active') : te('status.inactive') ?></span>
              </td>
              <td class="text-end whitespace-nowrap">
                <?php if ($gate?->allows('routes.manage')): ?>
                  <a href="/zones/<?= (int)$z['id'] ?>/edit" class="text-sm text-link hover:underline me-3"><?= te('action.edit') ?></a>
                  <form method="POST" action="/zones/<?= (int)$z['id'] ?>" class="inline">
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
