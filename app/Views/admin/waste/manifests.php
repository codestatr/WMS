<?php
$statusColors = ['draft'=>'badge-neutral','issued'=>'badge-info','in_transit'=>'badge-warning','disposed'=>'badge-success','cancelled'=>'badge-danger'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.hazard_manifests') ?></h2>
    <div class="flex gap-2">
      <a href="/waste" class="btn-secondary text-sm">← Waste Records</a>
      <?php if ($gate?->allows('waste.manage')): ?>
        <a href="/waste/manifests/create" class="btn-primary text-sm">+ New Manifest</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($manifests)): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('alert', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Consignment No.</th><th><?= t('common.auto.generator') ?></th><th>Category</th><th>Quantity</th><th>Date</th><th><?= t('common.auto.transporter') ?></th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($manifests as $m): ?>
            <tr>
              <td class="font-mono text-sm font-medium"><?= e($m['consignment_no']) ?></td>
              <td class="text-sm"><?= e($m['generator_name']) ?></td>
              <td class="text-sm"><?= e($m['category_name'] ?? '-') ?></td>
              <td class="text-sm font-mono"><?= number_format((float)$m['quantity_kg'],1) ?> kg</td>
              <td class="text-sm"><?= e(substr($m['manifest_date'],0,10)) ?></td>
              <td class="text-sm"><?= e($m['driver_name'] ?? '-') ?></td>
              <td><span class="badge <?= $statusColors[$m['status']] ?? 'badge-neutral' ?>"><?= e(ucfirst(str_replace('_',' ',$m['status']))) ?></span></td>
              <td class="text-end">
                <a href="/waste/manifests/<?= (int)$m['id'] ?>/pdf" target="_blank"
                   class="text-sm text-link hover:underline"><?= ui_icon('printer') ?> PDF</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
