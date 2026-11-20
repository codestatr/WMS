<?php $isEdit=isset($producer)&&$producer!==null; ?>
<div class="max-w-xl space-y-4">
  <div class="flex items-center gap-3"><a href="/epr/producers" class="text-muted hover:text-base">← Producers</a><h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2></div>
  <form method="POST" action="<?= $isEdit?'/epr/producers/'.e($producer['id']):'/epr/producers' ?>" class="card space-y-4">
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>
    <div><label class="form-label">Company Name *</label>
      <input type="text" name="name" value="<?= e($old['name']??'') ?>" class="form-input <?= isset($errors['name'])?'border-red-500':'' ?>" required maxlength="200">
      <?php if (!empty($errors['name'])): ?><p class="text-red-600 text-xs mt-1"><?= e($errors['name'][0]) ?></p><?php endif; ?></div>
    <div class="grid grid-cols-2 gap-4">
      <div class="col-span-2"><label class="form-label">Registration Number / Tax ID</label><input type="text" name="tax_id" value="<?= e($old['tax_id']??$old['registration_number']??'') ?>" class="form-input" maxlength="80"></div>
    </div>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="form-label"><?= t('common.auto.contact_email') ?></label><input type="email" name="contact_email" value="<?= e($old['contact_email']??'') ?>" class="form-input"></div>
    </div>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="form-label"><?= t('common.auto.contact_phone') ?></label><input type="tel" name="contact_phone" value="<?= e($old['contact_phone']??'') ?>" class="form-input"></div>
      <?php if ($isEdit): ?>
        <div><label class="form-label">Status</label>
          <select name="status" class="form-input">
            <?php foreach (['pending','active'] as $s): ?><option value="<?= e($s) ?>" <?= ($old['status']??'pending')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
          </select></div>
      <?php endif; ?>
    </div>
    <div><label class="form-label">Product Categories (comma-separated)</label>
      <input type="text" name="product_categories" value="<?= e(is_array($old['product_categories']??null)?implode(',',$old['product_categories']):($old['product_categories']??'')) ?>" class="form-input" placeholder="e.g. Plastics, Electronics, Glass"></div>
    <div class="flex justify-end gap-3"><a href="/epr/producers" class="btn-secondary">Cancel</a><button type="submit" class="btn-primary"><?= $isEdit?'Save':'Register' ?></button></div>
  </form>
</div>
