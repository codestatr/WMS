<?php $isEdit = $driver !== null; $old = $old ?? ($driver ?? []); $errors = $errors ?? []; ?>
<div class="max-w-xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/drivers" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>
  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="POST" action="<?= $isEdit ? '/drivers/'.(int)$driver['id'] : '/drivers' ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>
    <div class="card space-y-4">
      <?php if (!$isEdit): ?>
        <p class="text-sm text-muted panel-tint">This will create a user account for the driver.</p>
        <div>
          <label for="df_name" class="form-label">Full Name *</label>
          <input type="text" id="df_name" name="name" value="<?= e($old['name'] ?? '') ?>" class="form-input <?= !empty($errors['name'])?'border-red-500':'' ?>" required>
          <?php if (!empty($errors['name'])): ?><p class="form-error"><?= e($errors['name'][0]) ?></p><?php endif; ?>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label for="df_phone" class="form-label">Phone *</label>
            <input type="tel" id="df_phone" name="phone" value="<?= e($old['phone'] ?? '') ?>" class="form-input <?= !empty($errors['phone'])?'border-red-500':'' ?>" required>
            <?php if (!empty($errors['phone'])): ?><p class="form-error"><?= e($errors['phone'][0]) ?></p><?php endif; ?>
          </div>
          <div>
            <label for="df_email" class="form-label">Email</label>
            <input type="email" id="df_email" name="email" value="<?= e($old['email'] ?? '') ?>" class="form-input">
          </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label for="df_pw" class="form-label">Password *</label>
            <input type="password" id="df_pw" name="password" class="form-input <?= !empty($errors['password'])?'border-red-500':'' ?>" required autocomplete="new-password">
            <p class="text-xs text-muted mt-1">At least <?= password_min_length($tenant ?? null) ?> characters with uppercase, lowercase, a number, and a symbol.</p>
            <?php if (!empty($errors['password'])): ?><p class="form-error"><?= e($errors['password'][0]) ?></p><?php endif; ?>
          </div>
        </div>
        <hr class="border-surface">
      <?php endif; ?>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label for="df_lic" class="form-label"><?= t('common.auto.licence_number') ?></label>
          <input type="text" id="df_lic" name="licence_number" value="<?= e($old['licence_number'] ?? '') ?>" class="form-input">
        </div>
        <div>
          <label for="df_lice" class="form-label"><?= t('common.auto.licence_expiry') ?></label>
          <input type="date" id="df_lice" name="licence_expiry" value="<?= e($old['licence_expiry'] ?? '') ?>" class="form-input">
        </div>
        <div>
          <label for="df_lclass" class="form-label"><?= t('common.auto.licence_class') ?></label>
          <input type="text" id="df_lclass" name="licence_class" value="<?= e($old['licence_class'] ?? '') ?>" class="form-input" placeholder="C, CE, D…">
        </div>
        <?php if ($isEdit): ?>
          <div>
            <label for="df_status" class="form-label">Status</label>
            <select id="df_status" name="status" class="form-input">
              <?php foreach (['active','suspended','inactive'] as $s): ?>
                <option value="<?= e($s) ?>" <?= ($old['status'] ?? 'active') === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div>
          <label for="df_ecname" class="form-label"><?= t('common.auto.emergency_contact') ?></label>
          <input type="text" id="df_ecname" name="emergency_contact_name" value="<?= e($old['emergency_contact_name'] ?? '') ?>" class="form-input">
        </div>
        <div>
          <label for="df_ecphone" class="form-label"><?= t('common.auto.emergency_contact_phone') ?></label>
          <input type="tel" id="df_ecphone" name="emergency_contact_phone" value="<?= e($old['emergency_contact_phone'] ?? '') ?>" class="form-input">
        </div>
      </div>
      <div>
        <label for="df_notes" class="form-label">Notes</label>
        <textarea id="df_notes" name="notes" rows="2" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
      </div>
    </div>
    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="<?= $isEdit ? '/drivers/'.(int)$driver['id'] : '/drivers' ?>" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
