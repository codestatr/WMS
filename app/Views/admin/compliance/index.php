<?php
$statusColors = [
    'current'       => 'badge-success',
    'expiring_soon' => 'badge-warning',
    'expired'       => 'badge-danger',
    'pending'       => 'badge-warning',
    'exempted'      => 'badge-neutral',
];
$statusIcons = [
    'current' => 'check', 'expiring_soon' => 'alert', 'expired' => 'close',
    'pending' => 'clock', 'exempted' => 'circle',
];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.compliance_register') ?></h2>
    <?php if ($gate?->allows('compliance.manage')): ?>
      <a href="/compliance/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
    <?php endif; ?>
  </div>

  <!-- Expiry alert banner -->
  <?php if (!empty($expiring)): ?>
    <div class="panel-tint border-amber-400 text-amber-900">
      <p class="font-semibold text-sm mb-2"><?= ui_icon('alert') ?> Items expiring within 60 days</p>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-1">
        <?php foreach (array_slice($expiring, 0, 8) as $e): ?>
          <p class="text-xs">
            • <a href="/compliance/<?= (int)$e['id'] ?>" class="underline font-medium"><?= e($e['template_name']) ?></a>
            - <?= e(substr($e['expiry_date'] ?? '-', 0, 10)) ?>
            <?php if ($e['verify_note']): ?>
              <span class="text-amber-600" title="<?= te('common.verify') ?: 'Verify' ?>"><?= ui_icon('search') ?></span>
            <?php endif; ?>
          </p>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label for="status" class="form-label"><?= te('common.status') ?: 'Status' ?></label>
      <select id="status" name="status" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>>
            <?= e(ucwords(str_replace('_', ' ', $s))) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="reference_type" class="form-label"><?= t('common.auto.reference_type') ?></label>
      <select id="reference_type" name="reference_type" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach (['vehicle', 'driver', 'tenant'] as $rt): ?>
          <option value="<?= e($rt) ?>" <?= ($filters['reference_type'] ?? '') === $rt ? 'selected' : '' ?>>
            <?= e(ucfirst($rt)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if (array_filter($filters)): ?>
      <a href="/compliance" class="btn-secondary"><?= te('action.cancel') ?></a>
    <?php endif; ?>
  </form>

  <!-- Table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($instances)): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('clipboard', 'ui-icon text-4xl') ?>
        <p class="mt-2"><?= te('general.no_results') ?></p>
      </div>
    <?php else: ?>
      <table class="table-brand" aria-label="Compliance Register">
        <thead>
          <tr>
            <th>Document / Licence</th>
            <th>Category</th>
            <th><?= t('common.auto.reference') ?></th>
            <th>Licence No.</th>
            <th><?= t('common.auto.issue_date') ?></th>
            <th><?= t('common.auto.expiry_date') ?></th>
            <th><?= te('common.status') ?: 'Status' ?></th>
            <th><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($instances as $inst): ?>
            <?php
            $expiryDate = $inst['expiry_date'] ? new DateTime($inst['expiry_date']) : null;
            $daysLeft   = $expiryDate ? (int) (new DateTime())->diff($expiryDate)->days * ($expiryDate >= new DateTime() ? 1 : -1) : null;
            ?>
            <tr>
              <td class="font-medium">
                <a href="/compliance/<?= (int)$inst['id'] ?>" class="text-link hover:underline">
                  <?= e($inst['template_name']) ?>
                </a>
                <?php if ($inst['verify_note']): ?>
                  <span class="badge badge-warning ms-1 text-xs" title="<?= e($inst['verify_note']) ?>"><?= ui_icon('search') ?> Verify</span>
                <?php endif; ?>
              </td>
              <td class="text-sm"><?= e(ucfirst($inst['category'] ?? '-')) ?></td>
              <td class="text-sm text-muted">
                <?php if ($inst['reference_type']): ?>
                  <?= e(ucfirst($inst['reference_type'])) ?> #<?= (int)$inst['reference_id'] ?>
                <?php else: ?>-<?php endif; ?>
              </td>
              <td class="font-mono text-sm"><?= e($inst['licence_number'] ?? '-') ?></td>
              <td class="text-sm"><?= e(substr($inst['issue_date'] ?? '-', 0, 10)) ?></td>
              <td class="text-sm <?= $daysLeft !== null && $daysLeft <= 30 && $daysLeft >= 0 ? 'text-amber-700 font-semibold' : ($daysLeft !== null && $daysLeft < 0 ? 'text-red-600 font-semibold' : '') ?>">
                <?= e(substr($inst['expiry_date'] ?? '-', 0, 10)) ?>
                <?php if ($daysLeft !== null && $daysLeft >= 0 && $daysLeft <= 60): ?>
                  <span class="text-xs">(<?= $daysLeft ?>d)</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?= $statusColors[$inst['status']] ?? 'badge-neutral' ?>">
                  <?= ui_icon($statusIcons[$inst['status']] ?? 'circle') ?>
                  <?= e(ucwords(str_replace('_', ' ', $inst['status']))) ?>
                </span>
              </td>
              <td class="text-end whitespace-nowrap">
                <a href="/compliance/<?= (int)$inst['id'] ?>" class="text-sm text-link hover:underline">
                  <?= te('action.view') ?>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
