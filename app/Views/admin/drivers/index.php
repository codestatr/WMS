<?php /* Drivers list */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800">Drivers</h2>
    <?php if ($gate?->allows('drivers.manage')): ?>
      <a href="/drivers/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
    <?php endif; ?>
  </div>
  <?php if (!empty($expiring)): ?>
    <div class="panel-tint border-amber-400 text-amber-900 text-sm space-y-1">
      <p class="font-semibold"><?= ui_icon('alert') ?> Licence Expiry Alerts (next 30 days)</p>
      <?php foreach ($expiring as $d): ?>
        <p>• <?= e($d['name']) ?> - licence expires <?= e(substr($d['licence_expiry'],0,10)) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="GET" class="card flex gap-3 items-end">
    <div class="flex-1"><label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($query) ?>" class="form-input"></div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if ($query): ?><a href="/drivers" class="btn-secondary"><?= te('action.cancel') ?></a><?php endif; ?>
  </form>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($drivers)): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('user', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Name</th><th>Phone</th><th>Licence</th><th>Licence Expiry</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($drivers as $d): ?>
            <?php $exp = $d['licence_expiry'] ? new DateTime($d['licence_expiry']) : null; $alert = $exp && $exp->diff(new DateTime())->days <= 30 && $exp >= new DateTime(); ?>
            <tr>
              <td class="font-medium"><a href="/drivers/<?= (int)$d['id'] ?>" class="text-link hover:underline"><?= e($d['name']) ?></a></td>
              <td class="font-mono text-sm"><?= e($d['phone'] ?? $d['user_phone'] ?? '-') ?></td>
              <td class="text-sm font-mono"><?= e($d['licence_number'] ?? '-') ?></td>
              <td class="text-sm <?= $alert ? 'text-amber-700 font-semibold' : '' ?>">
                <?= e(substr($d['licence_expiry']??'-',0,10)) ?><?= $alert ? ui_icon('alert') : '' ?>
              </td>
              <td><span class="badge <?= $d['status']==='active' ? 'badge-success' : 'badge-neutral' ?>">
                <?= ui_icon($d['status'] === 'active' ? 'check' : 'circle') ?>
                <?= e(ucfirst($d['status'])) ?></span>
              </td>
              <td class="text-end">
                <a href="/drivers/<?= (int)$d['id'] ?>/edit" class="text-sm text-link hover:underline"><?= te('action.edit') ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
