<?php
$statusColors = ['active'=>'badge-success','maintenance'=>'badge-warning','retired'=>'badge-neutral'];
$currency = $tenant?->currencyCode() ?? 'KES';
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.vehicles') ?></h2>
    <?php if ($gate?->allows('vehicles.manage')): ?>
      <a href="/vehicles/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
    <?php endif; ?>
  </div>

  <?php if (!empty($expiring)): ?>
    <div class="panel-tint border-amber-400 text-amber-900 text-sm space-y-1">
      <p class="font-semibold"><?= ui_icon('alert') ?> Expiry Alerts (next 30 days)</p>
      <?php foreach ($expiring as $e): ?>
        <p>• <?= e($e['registration']) ?> - <?= e(ucfirst($e['alert_type'])) ?> expires <?= e(substr($e['alert_date'],0,10)) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (!empty($maintenanceDue)): ?>
    <div class="panel-tint border-amber-400 text-sm space-y-1" role="status">
      <p class="font-semibold"><?= ui_icon('wrench') ?> Maintenance due (next 30 days)</p>
      <?php foreach ($maintenanceDue as $alert): ?>
        <p class="<?= $alert['alert_status'] === 'overdue' ? 'text-red-700 font-semibold' : '' ?>">
          • <a href="/vehicles/<?= (int)$alert['vehicle_id'] ?>" class="text-link hover:underline"><?= e($alert['registration']) ?></a>
          — <?= e($alert['type']) ?> <?= $alert['alert_status'] === 'overdue' ? 'overdue' : 'due' ?> <?= e(substr($alert['next_due_at'],0,10)) ?>
        </p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="GET" class="card flex gap-3 items-end">
    <div class="flex-1"><label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($query) ?>" class="form-input"></div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if ($query): ?><a href="/vehicles" class="btn-secondary"><?= te('action.cancel') ?></a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($vehicles)): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('truck', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Registration</th><th>Type</th><th>Make/Model</th><th>Capacity</th><th>Insurance</th><th>Inspection</th><th><?= te('common.status') ?: 'Status' ?></th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($vehicles as $v): ?>
            <?php
            $insExpiry  = $v['insurance_expiry']  ? new DateTime($v['insurance_expiry'])  : null;
            $insExpiry2 = $v['inspection_expiry'] ? new DateTime($v['inspection_expiry']) : null;
            $now        = new DateTime();
            $insAlert   = $insExpiry  && $insExpiry->diff($now)->days  <= 30 && $insExpiry  >= $now;
            $inspAlert  = $insExpiry2 && $insExpiry2->diff($now)->days <= 30 && $insExpiry2 >= $now;
            ?>
            <tr>
              <td class="font-mono font-medium">
                <a href="/vehicles/<?= (int)$v['id'] ?>" class="text-link hover:underline"><?= e($v['registration']) ?></a>
              </td>
              <td class="text-sm"><?= e(ucfirst($v['type'] ?? '')) ?></td>
              <td class="text-sm"><?= e(trim(($v['make'] ?? '') . ' ' . ($v['model'] ?? ''))) ?: '-' ?></td>
              <td class="text-sm"><?= $v['capacity_kg'] ? number_format((float)$v['capacity_kg']).'kg' : '-' ?></td>
              <td class="text-sm <?= $insAlert ? 'text-amber-700 font-semibold' : '' ?>">
                <?= e(substr($v['insurance_expiry'] ?? '-', 0, 10)) ?><?= $insAlert ? ui_icon('alert') : '' ?>
              </td>
              <td class="text-sm <?= $inspAlert ? 'text-amber-700 font-semibold' : '' ?>">
                <?= e(substr($v['inspection_expiry'] ?? '-', 0, 10)) ?><?= $inspAlert ? ui_icon('alert') : '' ?>
              </td>
              <td><span class="badge <?= $statusColors[$v['status']] ?? 'badge-neutral' ?>">
                <?= ui_icon($v['status'] === 'active' ? 'check' : ($v['status'] === 'maintenance' ? 'wrench' : 'circle')) ?>
                <?= e(ucfirst($v['status'])) ?></span>
              </td>
              <td class="text-end whitespace-nowrap">
                <a href="/vehicles/<?= (int)$v['id'] ?>/edit" class="text-sm text-link hover:underline me-3"><?= te('action.edit') ?></a>
                <?php if ($gate?->allows('vehicles.manage')): ?>
                  <form method="POST" action="/vehicles/<?= (int)$v['id'] ?>" class="inline">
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
