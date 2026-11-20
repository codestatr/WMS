<?php $isEdit = $instance !== null; $old = $old ?? []; $errors = $errors ?? []; ?>
<div class="max-w-xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/compliance" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>

  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" action="/compliance" novalidate>
    <?= csrf_field() ?>
    <div class="card space-y-4">

      <div>
        <label for="cf_template" class="form-label">Compliance Type *</label>
        <select id="cf_template" name="template_id"
                class="form-input <?= !empty($errors['template_id']) ? 'border-red-500' : '' ?>" required>
          <option value="">- Select Type -</option>
          <?php
          $groups = [];
          foreach ($templates as $tpl) {
              $groups[$tpl['category']][] = $tpl;
          }
          foreach ($groups as $cat => $tpls):
          ?>
            <optgroup label="<?= e(ucfirst($cat)) ?>">
              <?php foreach ($tpls as $tpl): ?>
                <option value="<?= (int)$tpl['id'] ?>"
                        <?= ($old['template_id'] ?? '') == $tpl['id'] ? 'selected' : '' ?>>
                  <?= e($tpl['name']) ?>
                  <?php if ($tpl['verify_note']): ?> <?= ui_icon('search') ?><?php endif; ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['template_id'])): ?>
          <p class="form-error"><?= e($errors['template_id'][0]) ?></p>
        <?php endif; ?>
        <p class="text-xs text-amber-700 mt-1"><?= ui_icon('search') ?> Items marked require verification with your regulator before go-live.</p>
      </div>

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="cf_ref_type" class="form-label"><?= t('common.auto.reference_type') ?></label>
          <select id="cf_ref_type" name="reference_type" class="form-input">
            <option value="">General / Company</option>
            <option value="vehicle" <?= ($old['reference_type'] ?? '') === 'vehicle' ? 'selected' : '' ?>>Vehicle</option>
            <option value="driver"  <?= ($old['reference_type'] ?? '') === 'driver'  ? 'selected' : '' ?>>Driver</option>
          </select>
        </div>
        <div>
          <label for="cf_ref_id" class="form-label"><?= t('common.auto.reference_id') ?></label>
          <input type="number" id="cf_ref_id" name="reference_id"
                 value="<?= e($old['reference_id'] ?? '') ?>"
                 class="form-input" min="1">
        </div>
      </div>

      <div>
        <label for="cf_lic_no" class="form-label">Licence / Certificate Number</label>
        <input type="text" id="cf_lic_no" name="licence_number"
               value="<?= e($old['licence_number'] ?? '') ?>" class="form-input">
      </div>

      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="cf_issue" class="form-label"><?= t('common.auto.issue_date') ?></label>
          <input type="date" id="cf_issue" name="issue_date"
                 value="<?= e($old['issue_date'] ?? '') ?>" class="form-input">
        </div>
        <div>
          <label for="cf_expiry" class="form-label"><?= t('common.auto.expiry_date') ?></label>
          <input type="date" id="cf_expiry" name="expiry_date"
                 value="<?= e($old['expiry_date'] ?? '') ?>" class="form-input">
        </div>
      </div>

      <div>
        <label for="cf_notes" class="form-label"><?= te('common.notes') ?: 'Notes' ?></label>
        <textarea id="cf_notes" name="notes" rows="2" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
      </div>
    </div>

    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="/compliance" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
