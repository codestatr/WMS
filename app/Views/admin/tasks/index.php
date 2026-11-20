<?php
$statusColors = ['pending'=>'badge-warning','in_progress'=>'badge-info','completed'=>'badge-success',
                 'skipped'=>'badge-neutral','problem'=>'badge-danger','missed'=>'badge-danger'];
$statusIcons  = ['pending'=>'clock','in_progress'=>'play','completed'=>'check','skipped'=>'forward','problem'=>'alert','missed'=>'close'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.collection_tasks') ?></h2>
    <?php if ($gate?->allows('collection_tasks.manage')): ?>
      <form method="POST" action="/tasks/process-missed" class="inline">
        <?= csrf_field() ?>
        <button type="submit" class="btn-secondary text-sm"><?= ui_icon('refresh') ?> Re-collect missed</button>
      </form>
    <?php endif; ?>
  </div>

  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label for="tf_status" class="form-label">Status</label>
      <select id="tf_status" name="status" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status']??'') === $s ? 'selected' : '' ?>>
            <?= e(ucfirst(str_replace('_',' ',$s))) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="tf_driver" class="form-label">Driver</label>
      <select id="tf_driver" name="driver_id" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($drivers as $d): ?>
          <option value="<?= (int)$d['id'] ?>" <?= ($filters['driver_id']??'') == $d['id'] ? 'selected' : '' ?>>
            <?= e($d['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="tf_date" class="form-label">Date</label>
      <input type="date" id="tf_date" name="date" value="<?= e($filters['date'] ?? date('Y-m-d')) ?>" class="form-input">
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <a href="/tasks" class="btn-secondary"><?= te('action.cancel') ?></a>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('clipboard', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th>Customer</th><th><?= t('common.auto.plus_code') ?></th><th>Driver / Collector</th><th>Date</th>
            <th>Weight</th><th>Sorting</th><th>Proof</th><th>Status</th>
            <?php if ($gate?->allows('collection_tasks.manage')): ?><th><span class="sr-only">Assign</span></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['data'] as $t): ?>
            <tr>
              <td class="text-sm font-medium"><?= e($t['customer_name'] ?? '-') ?></td>
              <td class="font-mono text-xs"><?= e($t['plus_code'] ?? '-') ?></td>
              <td class="text-sm"><?= e($t['driver_name'] ?? '-') ?></td>
              <td class="text-sm"><?= e(substr($t['scheduled_date'] ?? $t['created_at'] ?? '-', 0, 10)) ?></td>
              <td class="text-sm"><?= $t['weight_kg'] ? number_format((float)$t['weight_kg'],1).' kg' : '-' ?></td>
              <td class="text-xs">
                <?php $sq = $t['sorting_quality'] ?? 'not_checked'; ?>
                <?php if ($sq !== 'not_checked'): ?>
                  <span class="badge <?= $sq==='good'?'badge-success':($sq==='poor'?'badge-danger':'badge-warning') ?>">
                    <?= ui_icon($sq === 'good' ? 'check' : ($sq === 'poor' ? 'close' : 'info')) ?>
                    <?= e(ucfirst($sq)) ?>
                  </span>
                <?php else: ?>-<?php endif; ?>
              </td>
              <td class="text-xs">
                <?php if (!empty($t['proof_photo_path'])): ?>
                  <a href="/tasks/<?= (int)$t['id'] ?>/proof" target="_blank" rel="noopener" class="text-link hover:underline"><?= t('common.auto.view_photo') ?></a>
                <?php else: ?>-<?php endif; ?>
                <?php if (!empty($t['proof_confirmed_by'])): ?><span class="block text-muted"><?= e($t['proof_confirmed_by']) ?> · <?= e(str_replace('_',' ',$t['proof_confirmed_role'])) ?></span><?php endif; ?>
              </td>
              <td>
                <span class="badge <?= $statusColors[$t['status']] ?? 'badge-neutral' ?>">
                  <?= ui_icon($statusIcons[$t['status']] ?? 'circle') ?>
                  <?= e(ucfirst(str_replace('_',' ',$t['status']))) ?>
                </span>
              </td>
              <?php if ($gate?->allows('collection_tasks.manage')): ?>
                <td class="text-end">
                  <button type="button" class="text-xs text-link hover:underline"
                          onclick="document.getElementById('assign-<?= (int)$t['id'] ?>').classList.toggle('hidden')">
                    Assign
                  </button>
                </td>
              <?php endif; ?>
            </tr>
            <?php if ($gate?->allows('collection_tasks.manage')): ?>
              <tr id="assign-<?= (int)$t['id'] ?>" class="hidden bg-surface-tint">
                <td colspan="9" class="px-4 py-2">
                  <form method="POST" action="/tasks/<?= (int)$t['id'] ?>/assign" class="flex gap-3 items-end flex-wrap">
                    <?= csrf_field() ?>
                    <div>
                      <label class="form-label text-xs">Driver</label>
                      <select name="driver_id" class="form-input">
                        <option value="">- Unassign -</option>
                        <?php foreach ($drivers as $d): ?>
                          <option value="<?= (int)$d['id'] ?>" <?= ($t['driver_id']??null) == $d['id'] ? 'selected' : '' ?>>
                            <?= e($d['name']) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div>
                      <label class="form-label text-xs">Collector</label>
                      <select name="collector_id" class="form-input">
                        <option value="">- Unassign -</option>
                        <?php foreach ($collectors as $collector): ?>
                          <option value="<?= (int)$collector['id'] ?>" <?= ($t['collector_id']??null) == $collector['id'] ? 'selected' : '' ?>>
                            <?= e($collector['name']) ?><?= !empty($collector['phone']) ? ' — ' . e($collector['phone']) : '' ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <button type="submit" class="btn-primary text-sm"><?= te('action.save') ?></button>
                  </form>
                </td>
              </tr>
            <?php endif; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
