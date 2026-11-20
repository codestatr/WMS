<div class="max-w-3xl space-y-4">
  <div>
    <a href="/staff" class="text-muted hover:text-base">← Staff Accounts</a>
    <h2 class="text-xl font-bold text-brand-800 mt-2"><?= t('common.auto.create_staff_account') ?></h2>
    <p class="text-sm text-muted mt-1">The account stays pending until the staff member verifies their phone.</p>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error border-l-4 border-red-600 p-4" role="alert" aria-live="assertive">
      <p class="font-semibold mb-2">Please correct the following before creating the account:</p>
      <ul><?php foreach ($errors as $messages): foreach ((array)$messages as $message): ?><li><?= e($message) ?></li><?php endforeach; endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <form method="POST" action="/staff" class="space-y-4" novalidate>
    <?= csrf_field() ?>
    <div class="card grid grid-cols-1 md:grid-cols-2 gap-4">
      <div>
        <label for="staff_name" class="form-label">Full name *</label>
        <input id="staff_name" name="name" value="<?= e($old['name'] ?? '') ?>" class="form-input" required maxlength="150" autocomplete="name">
      </div>
      <div>
        <label for="staff_role" class="form-label">Role *</label>
        <select id="staff_role" name="role_id" class="form-input" required>
          <option value=""><?= t('common.auto.choose_a_role') ?></option>
          <?php foreach ($roles as $role): ?>
            <option value="<?= (int)$role['id'] ?>" <?= (string)($old['role_id'] ?? '') === (string)$role['id'] ? 'selected' : '' ?>><?= e($role['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="mt-1 text-xs text-muted">Drivers and community collectors use separate field accounts and job lists.</p>
      </div>
      <div>
        <label for="staff_phone" class="form-label">Phone *</label>
        <input id="staff_phone" name="phone" type="tel" value="<?= e($old['phone'] ?? '') ?>" class="form-input" required autocomplete="tel">
      </div>
      <div>
        <label for="staff_email" class="form-label">Email</label>
        <input id="staff_email" name="email" type="email" value="<?= e($old['email'] ?? '') ?>" class="form-input" autocomplete="email">
      </div>
      <div class="md:col-span-2 panel-tint text-sm">
        Initial password: <strong>12345678</strong>. The account stays pending until its phone OTP is verified.
        At first sign-in, the staff member must replace this password with one that meets the system password rules.
      </div>
    </div>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary"><?= t('common.auto.create_account') ?></button>
      <a href="/staff" class="btn-secondary">Cancel</a>
    </div>
  </form>
</div>
