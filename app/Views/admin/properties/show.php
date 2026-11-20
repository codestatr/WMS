<?php
/* Property detail with units and landlord statement */
$billingLabels = ['landlord'=>'Landlord Lump Sum','per_unit'=>'Per Unit','fee_split'=>'Fee Split','bulk_account'=>'Bulk Account'];
?>
<div class="max-w-4xl space-y-6">

  <!-- Header -->
  <div class="flex items-start justify-between gap-4 flex-wrap">
    <div>
      <nav class="text-sm text-muted mb-1">
        <a href="/properties" class="hover:text-primary"><?= te('nav.properties') ?></a>
        <span aria-hidden="true" class="mx-1">/</span>
        <span aria-current="page"><?= e($property['building_name'] ?? $property['plot_number'] ?? 'Property') ?></span>
      </nav>
      <h2 class="text-xl font-bold text-brand-800">
        <?= e($property['building_name'] ?? $property['plot_number'] ?? '#'.$property['id']) ?>
      </h2>
      <?php if ($property['plus_code']): ?>
        <p class="font-mono text-sm text-muted mt-0.5"><?= e($property['plus_code']) ?></p>
      <?php endif; ?>
    </div>
    <div class="flex gap-2">
      <?php if ($gate?->allows('properties.edit')): ?>
        <a href="/properties/<?= (int)$property['id'] ?>/edit" class="btn-secondary text-sm"><?= te('action.edit') ?></a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Details -->
  <div class="card">
    <dl class="grid grid-cols-2 sm:grid-cols-3 gap-x-8 gap-y-3 text-sm">
      <?php foreach ([
        ['Owner',        $property['owner_name'] ?? '-'],
        ['Owner Phone',  $property['owner_phone'] ?? '-'],
        ['Estate',       $property['estate_name'] ?? '-'],
        ['County / Constituency / Ward', $property['area_label'] ?? '-'],
        ['Plot No.',     $property['plot_number'] ?? '-'],
        ['LR Number',    $property['lr_number'] ?? '-'],
        ['Billing Mode', $billingLabels[$property['billing_mode']] ?? $property['billing_mode']],
        ['Total Units',  $property['unit_count'] ?? count($units)],
        ['Caretaker',    $property['caretaker_name'] ?? '-'],
        ['Caretaker Phone', $property['caretaker_phone'] ?? '-'],
      ] as [$label, $value]): ?>
        <div>
          <dt class="text-muted"><?= e($label) ?></dt>
          <dd class="font-medium"><?= e((string) $value) ?></dd>
        </div>
      <?php endforeach; ?>
      <?php if ($property['landmark']): ?>
        <div class="col-span-3">
          <dt class="text-muted">Landmark</dt>
          <dd><?= e($property['landmark']) ?></dd>
        </div>
      <?php endif; ?>
    </dl>
  </div>

  <!-- Units table -->
  <div class="card p-0">
    <div class="flex items-center justify-between px-4 py-3 border-b border-surface">
      <h3 class="font-semibold"><?= te('common.units') ?: 'Units' ?></h3>
      <?php if ($gate?->allows('properties.edit')): ?>
        <button type="button" class="btn-secondary text-sm"
                onclick="document.getElementById('add-unit-form').classList.toggle('hidden')">
          + <?= te('common.add_unit') ?: 'Add Unit' ?>
        </button>
      <?php endif; ?>
    </div>

    <!-- Add unit inline form -->
    <form id="add-unit-form" method="POST"
          action="/properties/<?= (int)$property['id'] ?>/units"
          class="hidden p-4 border-b border-surface bg-surface-tint">
      <?= csrf_field() ?>
      <div class="flex flex-wrap gap-3 items-end">
        <div>
          <label for="unit_number" class="form-label">Unit No. *</label>
          <input type="text" id="unit_number" name="unit_number" class="form-input w-24" required>
        </div>
        <div>
          <label for="unit_floor" class="form-label">Floor</label>
          <input type="text" id="unit_floor" name="floor" class="form-input w-20">
        </div>
        <div>
          <label for="unit_type" class="form-label">Type</label>
          <input type="text" id="unit_type" name="type" class="form-input w-32" placeholder="1BR, Studio…">
        </div>
        <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      </div>
    </form>

    <?php if (empty($units)): ?>
      <p class="px-4 py-6 text-muted text-sm text-center"><?= te('general.no_results') ?></p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="table-brand" aria-label="Units">
          <thead>
            <tr>
              <th>Unit</th><th>Floor</th><th>Type</th>
              <th><?= te('common.status') ?: 'Status' ?></th>
              <th>Occupant</th><th>Move-in</th>
              <?php if ($gate?->allows('properties.edit')): ?><th><span class="sr-only">Actions</span></th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($units as $u): ?>
              <tr>
                <td class="font-medium"><?= e($u['unit_number']) ?></td>
                <td><?= e($u['floor'] ?? '-') ?></td>
                <td><?= e($u['type'] ?? '-') ?></td>
                <td>
                  <span class="badge <?= $u['status'] === 'occupied' ? 'badge-success' : 'badge-neutral' ?>">
                    <?= ui_icon($u['status'] === 'occupied' ? 'check' : 'circle') ?>
                    <?= e(ucfirst($u['status'])) ?>
                  </span>
                </td>
                <td><?= e($u['occupant_name'] ?? '-') ?></td>
                <td class="text-sm"><?= e(substr($u['move_in'] ?? '-', 0, 10)) ?></td>
                <?php if ($gate?->allows('properties.edit')): ?>
                  <td>
                    <?php if ($u['status'] === 'vacant'): ?>
                      <button type="button"
                              onclick="document.getElementById('assign-<?= (int)$u['id'] ?>').classList.toggle('hidden')"
                              class="text-xs text-link hover:underline">Assign</button>
                    <?php else: ?>
                      <form method="POST" action="/properties/<?= (int)$property['id'] ?>/vacate" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="unit_id" value="<?= (int)$u['id'] ?>">
                        <input type="hidden" name="move_out" value="<?= date('Y-m-d') ?>">
                        <button type="submit" class="text-xs text-amber-700 hover:underline"
                                data-confirm="Mark unit as vacant?">Vacate</button>
                      </form>
                    <?php endif; ?>
                  </td>
                <?php endif; ?>
              </tr>
              <?php if ($gate?->allows('properties.edit')): ?>
                <tr id="assign-<?= (int)$u['id'] ?>" class="hidden bg-surface-tint">
                  <td colspan="7" class="px-4 py-3">
                    <form method="POST" action="/properties/<?= (int)$property['id'] ?>/assign" class="flex flex-wrap gap-3 items-end">
                      <?= csrf_field() ?>
                      <input type="hidden" name="unit_id" value="<?= (int)$u['id'] ?>">
                      <div>
                        <label class="form-label text-xs"><?= t('common.auto.customer_id') ?></label>
                        <input type="number" name="customer_id" class="form-input w-32" required>
                      </div>
                      <div>
                        <label class="form-label text-xs">Move-in Date</label>
                        <input type="date" name="move_in" value="<?= date('Y-m-d') ?>" class="form-input">
                      </div>
                      <button type="submit" class="btn-primary text-sm"><?= te('action.save') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endif; ?>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Landlord statement -->
  <?php if (!empty($statement)): ?>
  <div class="card p-0">
    <div class="px-4 py-3 border-b border-surface">
      <h3 class="font-semibold"><?= te('common.landlord_statement') ?: 'Landlord Statement' ?></h3>
    </div>
    <div class="overflow-x-auto">
      <table class="table-brand">
        <thead>
          <tr><th>Unit</th><th>Occupant</th><th>Move-in</th><th><?= t('common.auto.outstanding') ?></th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php
          $currency = $tenant?->currencyCode() ?? 'KES';
          foreach ($statement as $row):
          ?>
            <tr>
              <td><?= e($row['unit_number']) ?></td>
              <td><?= e($row['customer_name'] ?? '-') ?></td>
              <td class="text-sm"><?= e(substr($row['move_in'] ?? '-', 0, 10)) ?></td>
              <td class="font-mono text-sm">
                <?= format_money((int) $row['outstanding_minor'], $currency) ?>
              </td>
              <td>
                <?php $s = $row['last_invoice_status'] ?? null; ?>
                <?php if ($s): ?>
                  <span class="badge <?= $s === 'paid' ? 'badge-success' : ($s === 'overdue' ? 'badge-danger' : 'badge-warning') ?>">
                    <?= ui_icon($s === 'paid' ? 'check' : ($s === 'overdue' ? 'alert' : 'clock')) ?>
                    <?= te("status.{$s}") ?>
                  </span>
                <?php else: ?>
                  <span class="text-muted text-sm">-</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

</div>
