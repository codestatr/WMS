<?php
$statusColors = ['in_stock'=>'badge-neutral','deployed'=>'badge-success','damaged'=>'badge-danger','under_repair'=>'badge-warning','retired'=>'badge-neutral'];
$statusIcons  = ['in_stock'=>'circle','deployed'=>'check','damaged'=>'close','under_repair'=>'wrench','retired'=>'circle'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.bins') ?: 'Bins' ?></h2>
    <?php if ($gate?->allows('bins.manage')): ?>
      <a href="/bins/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
    <?php endif; ?>
  </div>

  <?php if (!empty($highFill)): ?>
    <div class="panel-tint border-amber-400 text-amber-900 text-sm space-y-1">
      <p class="font-semibold"><?= ui_icon('trash') ?> High Fill Level Alert (≥80%)</p>
      <?php foreach (array_slice($highFill,0,5) as $b): ?>
        <p>• <?= e($b['code']) ?> - <?= (int)$b['fill_level_pct'] ?>% <?= $b['customer_name'] ? '@ '.e($b['customer_name']) : '' ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-36"><label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($filters['q'] ?? '') ?>" class="form-input"></div>
    <div>
      <label for="status" class="form-label"><?= te('common.status') ?: 'Status' ?></label>
      <select id="status" name="status" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>><?= e(ucwords(str_replace('_',' ',$s))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if (array_filter($filters)): ?><a href="/bins" class="btn-secondary"><?= te('action.cancel') ?></a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($bins)): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('trash', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th><?= te('bins.code') ?></th><th><?= te('bins.type') ?></th><th><?= te('bins.size') ?></th><th><?= te('bins.location') ?></th><th><?= te('bins.fill_percent') ?></th><th><?= te('common.status') ?></th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($bins as $b): ?>
            <tr>
              <td class="font-mono font-medium">
                <a href="/bins/<?= (int)$b['id'] ?>" class="text-link hover:underline"><?= e($b['code']) ?></a>
              </td>
              <td class="text-sm"><?= e(ucwords(str_replace('_',' ',$b['type']??''))) ?></td>
              <td class="text-sm"><?= $b['size_litres'] ? e($b['size_litres']).'L' : '-' ?></td>
              <td class="text-sm"><?= e($b['customer_name'] ?? $b['location_label'] ?? '-') ?></td>
              <td>
                <?php if ($b['fill_level_pct'] !== null): ?>
                  <div class="flex items-center gap-2">
                    <div class="w-16 bg-gray-200 rounded-sm h-2" aria-hidden="true">
                      <div class="h-2 rounded-sm <?= (int)$b['fill_level_pct'] >= 80 ? 'bg-red-500' : 'bg-brand-600' ?>"
                           style="width:<?= max(0,min(100,(int)$b['fill_level_pct'])) ?>%"></div>
                    </div>
                    <span class="text-xs"><?= (int)$b['fill_level_pct'] ?>%</span>
                  </div>
                <?php else: ?>-<?php endif; ?>
              </td>
              <td><span class="badge <?= $statusColors[$b['status']] ?? 'badge-neutral' ?>">
                <?= ui_icon($statusIcons[$b['status']] ?? 'circle') ?>
                <?= e(ucwords(str_replace('_',' ',$b['status']))) ?></span>
              </td>
              <td class="text-end whitespace-nowrap">
                <a href="/bins/<?= (int)$b['id'] ?>/label" target="_blank" class="text-sm text-link hover:underline me-2"><?= ui_icon('printer') ?> <?= te('bins.print_qr_label') ?></a>
                <?php if ($gate?->allows('bins.manage')): ?>
                  <a href="/bins/<?= (int)$b['id'] ?>/edit" class="text-sm text-link hover:underline me-2"><?= te('action.edit') ?></a>
                  <form method="POST" action="/bins/<?= (int)$b['id'] ?>" class="inline">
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
