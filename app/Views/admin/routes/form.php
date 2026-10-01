<?php $isEdit = $route !== null; $old = $old ?? ($route ?? []); $errors = $errors ?? []; ?>
<div class="max-w-2xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/routes" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>
  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="POST" action="<?= $isEdit ? '/routes/'.(int)$route['id'] : '/routes' ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>
    <div class="card space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label for="r_name" class="form-label">Route Name *</label>
          <input type="text" id="r_name" name="name" value="<?= e($old['name'] ?? '') ?>"
                 class="form-input <?= !empty($errors['name']) ? 'border-red-500' : '' ?>" required>
          <?php if (!empty($errors['name'])): ?><p class="form-error"><?= e($errors['name'][0]) ?></p><?php endif; ?>
        </div>
        <div>
          <label for="r_zone" class="form-label">Zone *</label>
          <select id="r_zone" name="zone_id" class="form-input <?= !empty($errors['zone_id']) ? 'border-red-500' : '' ?>" required>
            <option value="">- Select Zone -</option>
            <?php foreach ($zones as $z): ?>
              <option value="<?= (int)$z['id'] ?>" <?= ($old['zone_id'] ?? $old['zone_id'] ?? '') == $z['id'] ? 'selected' : '' ?>>
                <?= e($z['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="r_vehicle" class="form-label">Vehicle</label>
          <select id="r_vehicle" name="vehicle_id" class="form-input">
            <option value="">- Unassigned -</option>
            <?php foreach ($vehicles as $v): ?>
              <option value="<?= (int)$v['id'] ?>" <?= ($old['vehicle_id'] ?? '') == $v['id'] ? 'selected' : '' ?>>
                <?= e($v['registration']) ?><?= $v['make'] ? ' - '.e($v['make'].' '.($v['model'] ?? '')) : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="r_driver" class="form-label">Driver</label>
          <select id="r_driver" name="driver_id" class="form-input">
            <option value="">- Unassigned -</option>
            <?php foreach ($drivers as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= ($old['driver_id'] ?? '') == $d['id'] ? 'selected' : '' ?>>
                <?= e($d['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="r_dist" class="form-label">Est. Distance (km)</label>
          <input type="number" id="r_dist" name="estimated_distance_km" step="0.1" min="0"
                 value="<?= e($old['estimated_distance_km'] ?? '') ?>" class="form-input">
        </div>
        <div>
          <label for="r_dur" class="form-label">Est. Duration (min)</label>
          <input type="number" id="r_dur" name="estimated_duration_min" step="1" min="0"
                 value="<?= e($old['estimated_duration_min'] ?? '') ?>" class="form-input">
        </div>
      </div>
      <div>
        <label for="r_notes" class="form-label"><?= te('common.notes') ?: 'Notes' ?></label>
        <textarea id="r_notes" name="notes" rows="2" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
      </div>
      <?php if ($isEdit): ?>
        <label class="flex items-center gap-2 text-sm cursor-pointer">
          <input type="checkbox" name="is_active" value="1" <?= ($old['is_active'] ?? 1) ? 'checked' : '' ?> class="h-4 w-4">
          Active
        </label>
      <?php endif; ?>
    </div>
    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="<?= $isEdit ? '/routes/'.(int)$route['id'] : '/routes' ?>" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
