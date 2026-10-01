<?php $isEdit = $zone !== null; $old = $old ?? ($zone ?? []); $errors = $errors ?? []; ?>
<div class="max-w-xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/zones" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>
  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="POST" action="<?= $isEdit ? '/zones/'.(int)$zone['id'] : '/zones' ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>
    <div class="card space-y-4">
      <div>
        <label for="z_name" class="form-label">Zone Name *</label>
        <input type="text" id="z_name" name="name" value="<?= e($old['name'] ?? '') ?>"
               class="form-input <?= !empty($errors['name']) ? 'border-red-500' : '' ?>" required>
        <?php if (!empty($errors['name'])): ?><p class="form-error"><?= e($errors['name'][0]) ?></p><?php endif; ?>
      </div>
      <div>
        <label for="z_color" class="form-label">Colour</label>
        <div class="flex gap-3 items-center">
          <input type="color" id="z_color" name="color" value="<?= e($old['color'] ?? theme_color('sidebar-active-bg')) ?>"
                 class="h-10 w-16 rounded border border-input cursor-pointer">
          <input type="text" name="color_hex" id="z_color_hex" value="<?= e($old['color'] ?? theme_color('sidebar-active-bg')) ?>"
                 class="form-input w-32 font-mono" pattern="^#[0-9A-Fa-f]{6}$">
        </div>
      </div>
      <div>
        <label for="z_area_list" class="form-label">Area List (CSV of neighbourhood names)</label>
        <textarea id="z_area_list" name="area_list" rows="3"
                  class="form-input" placeholder="Westlands, Parklands, Lavington"><?= e($old['area_list'] ?? '') ?></textarea>
      </div>
      <div>
        <label for="z_notes" class="form-label"><?= te('common.notes') ?: 'Notes' ?></label>
        <textarea id="z_notes" name="notes" rows="2" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
      </div>
      <?php if ($isEdit): ?>
        <label class="flex items-center gap-2 text-sm cursor-pointer">
          <input type="checkbox" name="is_active" value="1" <?= ($old['is_active'] ?? 1) ? 'checked' : '' ?> class="h-4 w-4">
          Active
        </label>
      <?php endif; ?>
    </div>
    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="<?= $isEdit ? '/zones/'.(int)$zone['id'] : '/zones' ?>" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
<script>
  document.getElementById('z_color')?.addEventListener('input', e => {
    document.getElementById('z_color_hex').value = e.target.value;
  });
  document.getElementById('z_color_hex')?.addEventListener('input', e => {
    if (/^#[0-9A-Fa-f]{6}$/.test(e.target.value)) document.getElementById('z_color').value = e.target.value;
  });
</script>
