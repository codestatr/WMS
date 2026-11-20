<?php $isEdit = isset($permit) && $permit !== null; ?>
<div class="max-w-xl space-y-4">
  <div class="flex items-center gap-3">
    <a href="/permits" class="text-muted hover:text-base">← Permits</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>
  <form method="POST" action="<?= $isEdit ? '/permits/'.e($permit['id']) : '/permits' ?>" class="card space-y-4" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>

    <div class="grid grid-cols-2 gap-4">
      <div>
        <label for="permit_type" class="form-label"><?= t('common.auto.permit_type') ?><span class="text-red-500">*</span></label>
        <input type="text" id="permit_type" name="permit_type"
               value="<?= e($old['permit_type'] ?? '') ?>"
               list="permit-type-suggestions"
               class="form-input <?= isset($errors['permit_type']) ? 'border-red-500' : '' ?>"
               required maxlength="100" placeholder="e.g. NEMA Licence">
        <datalist id="permit-type-suggestions">
          <?php foreach (['NEMA Licence','County Waste Licence','Business Permit','Vehicle Roadworthiness',
                          'Driver Medical Certificate','OSHA Certificate','EPR Registration'] as $s): ?>
            <option value="<?= e($s) ?>">
          <?php endforeach; ?>
        </datalist>
        <?php if (!empty($errors['permit_type'])): ?>
          <p class="text-red-600 text-xs mt-1"><?= e($errors['permit_type'][0]) ?></p>
        <?php endif; ?>
      </div>
      <div>
        <label for="permit_number" class="form-label"><?= t('common.auto.permit_number') ?><span class="text-red-500">*</span></label>
        <input type="text" id="permit_number" name="permit_number"
               value="<?= e($old['permit_number'] ?? '') ?>"
               class="form-input <?= isset($errors['permit_number']) ? 'border-red-500' : '' ?>"
               required maxlength="100">
        <?php if (!empty($errors['permit_number'])): ?>
          <p class="text-red-600 text-xs mt-1"><?= e($errors['permit_number'][0]) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <div>
      <label for="issuing_authority" class="form-label"><?= t('common.auto.issuing_authority') ?></label>
      <input type="text" id="issuing_authority" name="issuing_authority"
             value="<?= e($old['issuing_authority'] ?? '') ?>" class="form-input" maxlength="200"
             placeholder="e.g. National Environment Management Authority (NEMA)">
    </div>

    <div class="grid grid-cols-2 gap-4">
      <div>
        <label for="issued_date" class="form-label"><?= t('common.auto.issued_date') ?></label>
        <input type="date" id="issued_date" name="issued_date"
               value="<?= e($old['issued_date'] ?? '') ?>" class="form-input">
      </div>
      <div>
        <label for="expiry_date" class="form-label"><?= t('common.auto.expiry_date') ?><span class="text-red-500">*</span></label>
        <input type="date" id="expiry_date" name="expiry_date"
               value="<?= e($old['expiry_date'] ?? '') ?>"
               class="form-input <?= isset($errors['expiry_date']) ? 'border-red-500' : '' ?>" required>
        <?php if (!empty($errors['expiry_date'])): ?>
          <p class="text-red-600 text-xs mt-1"><?= e($errors['expiry_date'][0]) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <div class="grid grid-cols-2 gap-4">
      <div>
        <label for="holder_name" class="form-label"><?= t('common.auto.holder_name') ?></label>
        <input type="text" id="holder_name" name="holder_name"
               value="<?= e($old['holder_name'] ?? '') ?>" class="form-input" maxlength="200">
      </div>
      <div>
        <label for="holder_type" class="form-label"><?= t('common.auto.holder_type') ?></label>
        <select id="holder_type" name="holder_type" class="form-input">
          <?php foreach (['company'=>'Company','vehicle'=>'Vehicle','driver'=>'Driver','individual'=>'Individual'] as $v=>$l): ?>
            <option value="<?= e($v) ?>" <?= ($old['holder_type']??'company')===$v?'selected':'' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div>
      <label for="reminder_days" class="form-label"><?= t('common.auto.reminder_days_before_expiry') ?></label>
      <input type="number" id="reminder_days" name="reminder_days" min="1" max="365"
             value="<?= e($old['reminder_days'] ?? 30) ?>" class="form-input w-32">
    </div>

    <div>
      <label for="notes" class="form-label">Notes</label>
      <textarea id="notes" name="notes" rows="2" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
    </div>

    <div class="flex justify-end gap-3">
      <a href="/permits" class="btn-secondary">Cancel</a>
      <button type="submit" class="btn-primary"><?= $isEdit ? 'Save Changes' : 'Add Permit' ?></button>
    </div>
  </form>
</div>
