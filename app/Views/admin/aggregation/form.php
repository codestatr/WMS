<?php $isEdit=isset($centre)&&$centre!==null; ?>
<div class="max-w-xl space-y-4">
  <div class="flex items-center gap-3">
    <a href="/aggregation" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>
  <form method="POST" action="<?= $isEdit ? '/aggregation/'.e($centre['id']) : '/aggregation' ?>" class="card space-y-4">
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>
    <div><label class="form-label"><?= te('common.name') ?> *</label>
      <input type="text" name="name" value="<?= e($old['name']??'') ?>" class="form-input <?= isset($errors['name'])?'border-red-500':'' ?>" required maxlength="200">
      <?php if (!empty($errors['name'])): ?><p class="text-red-600 text-xs mt-1"><?= e($errors['name'][0]) ?></p><?php endif; ?></div>
    <div><label class="form-label"><?= te('aggregation.location_address') ?></label><input type="text" name="location_name" value="<?= e($old['location_name']??'') ?>" class="form-input" maxlength="300"></div>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="form-label"><?= te('aggregation.contact_name') ?></label><input type="text" name="contact_name" value="<?= e($old['contact_name']??'') ?>" class="form-input" maxlength="150"></div>
      <div><label class="form-label"><?= te('aggregation.contact_phone') ?></label><input type="tel" name="contact_phone" value="<?= e($old['contact_phone']??'') ?>" class="form-input" maxlength="30"></div>
    </div>
    <?php if ($isEdit): ?>
      <div><label class="form-label"><?= te('common.status') ?></label>
        <select name="status" class="form-input">
          <?php foreach (['active','inactive','closed'] as $s): ?><option value="<?= e($s) ?>" <?= ($old['status']??'active')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
        </select></div>
    <?php endif; ?>
    <div><label class="form-label"><?= te('common.notes') ?></label><textarea name="notes" rows="2" class="form-input"><?= e($old['notes']??'') ?></textarea></div>
    <div class="flex justify-end gap-3"><a href="/aggregation" class="btn-secondary"><?= te('action.cancel') ?></a><button type="submit" class="btn-primary"><?= $isEdit ? te('action.save') : te('aggregation.add_centre') ?></button></div>
  </form>
</div>
