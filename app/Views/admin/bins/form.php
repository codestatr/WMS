<?php $isEdit = $bin !== null; $old = $old ?? ($bin ?? []); $errors = $errors ?? []; ?>
<div class="max-w-xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/bins" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>
  <form method="POST" action="<?= $isEdit ? '/bins/'.(int)$bin['id'] : '/bins' ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>
    <div class="card space-y-4">
      <?php if (!$isEdit): ?>
        <div>
          <label for="bf_code" class="form-label"><?= te('bins.code') ?> *</label>
          <div class="flex gap-2">
            <input type="text" id="bf_code" name="code" value="<?= e($old['code'] ?? $suggestedCode ?? '') ?>"
                   class="form-input font-mono uppercase flex-1 <?= !empty($errors['code'])?'border-red-500':'' ?>" required>
            <button type="button" class="btn-secondary text-sm whitespace-nowrap"
                    onclick="document.getElementById('bf_code').value='<?= e($suggestedCode) ?>'"><?= te('bins.generate') ?></button>
          </div>
          <?php if (!empty($errors['code'])): ?><p class="form-error"><?= e($errors['code'][0]) ?></p><?php endif; ?>
        </div>
      <?php endif; ?>
      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="bf_type" class="form-label"><?= te('bins.type') ?></label>
          <input type="text" id="bf_type" name="type" value="<?= e($old['type'] ?? 'wheelie_bin') ?>" class="form-input">
        </div>
        <div>
          <label for="bf_size" class="form-label"><?= te('bins.size_litres') ?></label>
          <input type="number" id="bf_size" name="size_litres" value="<?= e($old['size_litres'] ?? '') ?>" min="0" step="1" class="form-input">
        </div>
        <div>
          <label for="bf_material" class="form-label"><?= te('bins.material') ?></label>
          <input type="text" id="bf_material" name="material" value="<?= e($old['material'] ?? '') ?>" class="form-input" placeholder="HDPE, Steel…">
        </div>
        <div>
          <label for="bf_color" class="form-label"><?= te('bins.colour') ?></label>
          <input type="text" id="bf_color" name="color" value="<?= e($old['color'] ?? '') ?>" class="form-input" placeholder="e.g. brand green">
        </div>
        <div>
          <label for="bf_cond" class="form-label"><?= te('bins.condition') ?></label>
          <select id="bf_cond" name="condition" class="form-input">
            <?php foreach (['new','good','fair','damaged','under_repair'] as $c): ?>
              <option value="<?= e($c) ?>" <?= ($old['condition']??'new')===$c?'selected':'' ?>><?= e(ucwords(str_replace('_',' ',$c))) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php if ($isEdit): ?>
          <div>
            <label for="bf_status" class="form-label"><?= te('common.status') ?: 'Status' ?></label>
            <select id="bf_status" name="status" class="form-input">
              <?php foreach (['in_stock','deployed','damaged','under_repair','retired'] as $s): ?>
                <option value="<?= e($s) ?>" <?= ($old['status']??'in_stock')===$s?'selected':'' ?>><?= e(ucwords(str_replace('_',' ',$s))) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div>
          <label for="bf_loc" class="form-label"><?= te('bins.service_location_id') ?></label>
          <select id="bf_loc" name="service_location_id" class="form-input">
            <option value="">No location assigned</option>
            <?php foreach (($locations ?? []) as $location): ?>
              <?php $locationTitle = trim(($location['customer_name'] ?? 'Customer') . ' — ' . ($location['label'] ?: 'Location')); ?>
              <option value="<?= (int) $location['id'] ?>" <?= (string)($old['service_location_id'] ?? '') === (string)$location['id'] ? 'selected' : '' ?>>
                <?= e($locationTitle) ?><?= !empty($location['plus_code']) ? ' · ' . e($location['plus_code']) : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php if (empty($locations)): ?><p class="text-xs text-muted mt-1">No service locations have been created yet. The bin can remain unassigned.</p><?php endif; ?>
        </div>
      </div>
      <div>
        <label for="bf_notes" class="form-label"><?= te('bins.notes') ?></label>
        <textarea id="bf_notes" name="notes" rows="2" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
      </div>
    </div>
    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="<?= $isEdit ? '/bins/'.(int)$bin['id'] : '/bins' ?>" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
