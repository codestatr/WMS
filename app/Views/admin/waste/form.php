<?php $errors = $errors ?? []; $old = $old ?? []; ?>
<div class="max-w-xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/waste" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.new_waste_record') ?></h2>
  </div>
  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="POST" action="/waste" enctype="multipart/form-data" novalidate class="card space-y-4">
    <?= csrf_field() ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div>
        <label for="wf_cat" class="form-label">Waste Category *</label>
        <select id="wf_cat" name="waste_category_id" class="form-input <?= !empty($errors['waste_category_id'])?'border-red-500':'' ?>" required>
          <option value="">- Select -</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= ($old['waste_category_id']??'') == $c['id'] ? 'selected' : '' ?>>
              <?= e($c['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['waste_category_id'])): ?><p class="form-error"><?= e($errors['waste_category_id'][0]) ?></p><?php endif; ?>
      </div>
      <div>
        <label for="wf_date" class="form-label">Trip Date *</label>
        <input type="date" id="wf_date" name="trip_date" value="<?= e($old['trip_date'] ?? date('Y-m-d')) ?>"
               class="form-input <?= !empty($errors['trip_date'])?'border-red-500':'' ?>" required>
        <?php if (!empty($errors['trip_date'])): ?><p class="form-error"><?= e($errors['trip_date'][0]) ?></p><?php endif; ?>
      </div>
      <div>
        <label for="wf_weight" class="form-label">Weight (kg)</label>
        <input type="number" id="wf_weight" name="weight_kg" step="0.1" min="0"
               value="<?= e($old['weight_kg'] ?? '') ?>" class="form-input" inputmode="decimal">
        <p class="text-xs text-muted mt-1">CO₂e diverted will be calculated automatically.</p>
      </div>
      <div>
        <label for="wf_slip" class="form-label">Weighbridge Slip No.</label>
        <input type="text" id="wf_slip" name="weighbridge_slip_no"
               value="<?= e($old['weighbridge_slip_no'] ?? '') ?>" class="form-input">
      </div>
      <div>
        <label for="wf_facility" class="form-label"><?= t('common.auto.disposal_facility') ?></label>
        <select id="wf_facility" name="facility_id" class="form-input">
          <option value="">- None -</option>
          <?php foreach ($facilities as $f): ?>
            <option value="<?= (int)$f['id'] ?>" <?= ($old['facility_id']??'') == $f['id'] ? 'selected' : '' ?>>
              <?= e($f['name']) ?> (<?= e($f['type']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="wf_vehicle" class="form-label"><?= t('common.auto.vehicle_id') ?></label>
        <input type="number" id="wf_vehicle" name="vehicle_id"
               value="<?= e($old['vehicle_id'] ?? '') ?>" class="form-input" min="1">
      </div>
      <div>
        <label for="wf_driver" class="form-label"><?= t('common.auto.driver_id') ?></label>
        <input type="number" id="wf_driver" name="driver_id"
               value="<?= e($old['driver_id'] ?? '') ?>" class="form-input" min="1">
      </div>
    </div>
    <!-- Weighbridge slip photo -->
    <div>
      <label for="wf_slip_photo" class="form-label"><?= t('common.auto.weighbridge_slip_photo') ?></label>
      <input type="file" id="wf_slip_photo" name="slip_photo" accept="image/*,.pdf" class="form-input">
    </div>
    <div>
      <label for="wf_notes" class="form-label">Notes</label>
      <textarea id="wf_notes" name="notes" rows="2" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
    </div>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="/waste" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
