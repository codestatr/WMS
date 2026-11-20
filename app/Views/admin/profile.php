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
</div>
