<div class="max-w-2xl space-y-5">
  <div>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.my_profile') ?></h2>
    <p class="text-sm text-muted">Update your staff account details.</p>
  </div>

  <form method="POST" action="/profile" class="card space-y-4">
    <?= csrf_field() ?>
    <div>
      <label for="name" class="form-label"><?= t('common.auto.full_name') ?></label>
      <input id="name" name="name" class="form-input w-full" value="<?= e($profile['name'] ?? '') ?>" required>
    </div>
    <div>
      <label for="email" class="form-label">Email</label>
      <input id="email" type="email" name="email" class="form-input w-full" value="<?= e($profile['email'] ?? '') ?>" required>
    </div>
    <div>
      <label for="preferred_locale" class="form-label">Language</label>
      <select id="preferred_locale" name="preferred_locale" class="form-input w-full">
        <?php foreach (config('app.supported_locales', ['en', 'sw']) as $supportedLocale): ?>
          <option value="<?= e($supportedLocale) ?>" <?= ($profile['preferred_locale'] ?? 'en') === $supportedLocale ? 'selected' : '' ?>><?= e(strtoupper($supportedLocale)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="flex items-center justify-between gap-3">
      <a href="/logout" class="btn-secondary">Sign out</a>
      <button type="submit" class="btn-primary"><?= t('common.auto.save_changes') ?></button>
    </div>
  </form>

  <form method="POST" action="/profile/password" class="card space-y-4">
    <?= csrf_field() ?>
    <div>
      <h3 class="text-lg font-semibold text-brand-800">Change password</h3>
      <p class="text-sm text-muted">Enter your current password, then choose a new one.</p>
    </div>
    <div>
      <label for="current_password" class="form-label">Current password</label>
      <input id="current_password" type="password" name="current_password" class="form-input w-full" autocomplete="current-password" required>
    </div>
    <div>
      <label for="password" class="form-label">New password</label>
      <input id="password" type="password" name="password" class="form-input w-full" autocomplete="new-password" required>
      <p class="text-xs text-muted mt-1">At least <?= password_min_length($tenant ?? null) ?> characters with uppercase, lowercase, a number, and a symbol.</p>
    </div>
    <div>
      <label for="password_confirmation" class="form-label">Confirm new password</label>
      <input id="password_confirmation" type="password" name="password_confirmation" class="form-input w-full" autocomplete="new-password" required>
    </div>
    <div class="flex justify-end">
      <button type="submit" class="btn-primary">Change password</button>
    </div>
  </form>
</div>
