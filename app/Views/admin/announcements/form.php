<?php $isEdit = isset($announcement) && $announcement !== null; ?>
<div class="max-w-2xl space-y-4">
  <div class="flex items-center gap-3">
    <a href="/announcements" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>

  <form method="POST" action="<?= $isEdit ? '/announcements/'.e($announcement['id']) : '/announcements' ?>"
        class="space-y-4" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>

    <!-- Title -->
    <div class="card space-y-4">
      <h3 class="font-semibold text-sm text-muted uppercase tracking-wide"> <?= te('announcements.content') ?></h3>

      <div>
        <label for="title" class="form-label"> <?= te('announcements.title') ?> <span class="text-red-500">*</span></label>
        <input type="text" id="title" name="title"
               value="<?= e($old['title'] ?? '') ?>"
               class="form-input <?= isset($errors['title']) ? 'border-red-500' : '' ?>"
               required maxlength="255">
        <?php if (!empty($errors['title'])): ?>
          <p class="text-red-600 text-xs mt-1"><?= e($errors['title'][0]) ?></p>
        <?php endif; ?>
      </div>

      <div>
        <label for="body" class="form-label"> <?= te('announcements.body') ?> <span class="text-red-500">*</span></label>
        <textarea id="body" name="body" rows="6"
                  class="form-input <?= isset($errors['body']) ? 'border-red-500' : '' ?>"
                  required><?= e($old['body'] ?? '') ?></textarea>
        <?php if (!empty($errors['body'])): ?>
          <p class="text-red-600 text-xs mt-1"><?= e($errors['body'][0]) ?></p>
        <?php endif; ?>
      </div>

      <div>
        <label for="type" class="form-label"> <?= te('announcements.type') ?></label>
        <select id="type" name="type" class="form-input">
          <?php foreach (['general' => 'General', 'disruption' => 'Disruption', 'alert' => 'Alert'] as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= (($old['type'] ?? 'general') === $value) ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="flex items-center gap-2 pt-2">
        <input type="checkbox" id="is_pinned" name="is_pinned" value="1" <?= !empty($old['is_pinned']) ? 'checked' : '' ?>>
        <label for="is_pinned" class="text-sm text-muted"> <?= te('announcements.pin_top') ?></label>
      </div>
    </div>

    <!-- Swahili translation -->
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm text-muted uppercase tracking-wide"> <?= te('announcements.swahili_optional') ?></h3>
      <p class="text-xs text-muted"> <?= te('announcements.review_translation') ?></p>
      <?php
      $trans = [];
      if (!empty($old['translations'])) {
          $trans = is_array($old['translations']) ? $old['translations'] : (json_decode($old['translations'],true) ?? []);
      }
      ?>
      <div>
        <label for="sw_title" class="form-label"> <?= te('announcements.swahili_title') ?></label>
        <input type="text" id="sw_title" name="sw_title"
               value="<?= e($trans['sw']['title'] ?? '') ?>" class="form-input" maxlength="255">
      </div>
      <div>
        <label for="sw_body" class="form-label"> <?= te('announcements.swahili_body') ?></label>
        <textarea id="sw_body" name="sw_body" rows="4" class="form-input"><?= e($trans['sw']['body'] ?? '') ?></textarea>
      </div>
    </div>

    <!-- Publishing -->
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm text-muted uppercase tracking-wide"> <?= te('announcements.publishing') ?></h3>
      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="published_at" class="form-label"> <?= te('announcements.published_at') ?></label>
          <input type="datetime-local" id="published_at" name="published_at"
                 value="<?= e(str_replace(' ','T',substr($old['published_at']??'',0,16))) ?>" class="form-input">
          <p class="text-xs text-muted mt-1"> <?= te('announcements.draft_hint') ?></p>
        </div>
        <div>
          <label for="expires_at" class="form-label"> <?= te('announcements.expires_at') ?></label>
          <input type="datetime-local" id="expires_at" name="expires_at"
                 value="<?= e(str_replace(' ','T',substr($old['expires_at']??'',0,16))) ?>" class="form-input">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-4">
        <div>
          <label for="audience" class="form-label"> <?= te('announcements.audience') ?></label>
          <select id="audience" name="audience" class="form-input">
            <?php foreach (['all' => 'All users', 'customers' => 'Customers', 'drivers' => 'Drivers', 'collectors' => 'Collectors'] as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= (($old['audience'] ?? 'all') === $value) ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="type" class="form-label"> <?= te('announcements.type') ?></label>
          <select id="type" name="type" class="form-input">
            <?php foreach (['general' => 'General', 'disruption' => 'Disruption', 'alert' => 'Alert'] as $value => $label): ?>
              <option value="<?= e($value) ?>" <?= (($old['type'] ?? 'general') === $value) ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <div class="flex justify-end gap-3">
      <a href="/announcements" class="btn-secondary"> <?= te('announcements.cancel') ?></a>
      <button type="submit" class="btn-primary"><?= $isEdit ? te('announcements.save_changes') : te('announcements.create') ?></button>
    </div>
  </form>
</div>
