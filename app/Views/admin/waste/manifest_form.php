<?php $errors = $errors ?? []; $old = $old ?? []; ?>
<div class="max-w-xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/waste/manifests" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.new_hazard_manifest') ?></h2>
  </div>
  <div class="panel-tint border-amber-400 text-amber-900 text-sm">
    <?= ui_icon('alert') ?> This document records hazardous waste movement. A consignment number will be auto-generated.
    <strong>Verify all details with your regulator before issuing.</strong>
  </div>
  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="POST" action="/waste/manifests" novalidate class="card space-y-4">
    <?= csrf_field() ?>
    <div>
      <label for="mf_gen" class="form-label">Generator Name *</label>
      <input type="text" id="mf_gen" name="generator_name" value="<?= e($old['generator_name'] ?? '') ?>"
             class="form-input <?= !empty($errors['generator_name'])?'border-red-500':'' ?>" required>
      <?php if (!empty($errors['generator_name'])): ?><p class="form-error"><?= e($errors['generator_name'][0]) ?></p><?php endif; ?>
    </div>
    <div>
      <label for="mf_addr" class="form-label"><?= t('common.auto.generator_address') ?></label>
      <textarea id="mf_addr" name="generator_address" rows="2" class="form-input"><?= e($old['generator_address'] ?? '') ?></textarea>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div>
        <label for="mf_cat" class="form-label">Waste Category *</label>
        <select id="mf_cat" name="waste_category_id" class="form-input" required>
          <option value="">- Select -</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= ($old['waste_category_id']??'') == $c['id'] ? 'selected' : '' ?>>
              <?= e($c['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="mf_qty" class="form-label">Quantity (kg) *</label>
        <input type="number" id="mf_qty" name="quantity_kg" step="0.01" min="0"
               value="<?= e($old['quantity_kg'] ?? '') ?>" class="form-input" required>
      </div>
      <div>
        <label for="mf_date" class="form-label">Manifest Date *</label>
        <input type="date" id="mf_date" name="manifest_date" value="<?= e($old['manifest_date'] ?? date('Y-m-d')) ?>"
               class="form-input" required>
      </div>
      <div>
        <label for="mf_facility" class="form-label"><?= t('common.auto.disposal_facility') ?></label>
        <select id="mf_facility" name="facility_id" class="form-input">
          <option value="">- None -</option>
          <?php foreach ($facilities as $f): ?>
            <option value="<?= (int)$f['id'] ?>" <?= ($old['facility_id']??'') == $f['id'] ? 'selected' : '' ?>>
              <?= e($f['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="mf_transporter" class="form-label">Transporter (Driver ID)</label>
        <input type="number" id="mf_transporter" name="transporter_id"
               value="<?= e($old['transporter_id'] ?? '') ?>" class="form-input" min="1">
      </div>
    </div>
    <div>
      <label for="mf_desc" class="form-label">Description of Waste *</label>
      <textarea id="mf_desc" name="description" rows="3" class="form-input" required><?= e($old['description'] ?? '') ?></textarea>
    </div>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary"><?= t('common.auto.generate_manifest_pdf') ?></button>
      <a href="/waste/manifests" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
