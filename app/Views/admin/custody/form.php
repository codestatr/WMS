<?php /* Create custody record */ ?>
<div class="max-w-xl space-y-4">
  <div class="flex items-center gap-3">
    <a href="/custody" class="text-muted hover:text-base">← Custody</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.create_custody_record') ?></h2>
  </div>
  <form method="POST" action="/custody" class="card space-y-4" novalidate>
    <?= csrf_field() ?>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="form-label">Manifest Reference *</label>
        <input type="text" name="manifest_reference" value="<?= e($old['manifest_reference']??$newManifest) ?>"
               class="form-input font-mono" required maxlength="50">
        <p class="text-xs text-muted mt-1">Leave as generated or enter existing ref to add a step.</p></div>
      <div><label class="form-label"><?= t('common.auto.waste_category') ?></label>
        <select name="waste_category_id" class="form-input">
          <option value="">- Select -</option>
          <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="form-label">Weight *</label><input type="number" name="weight_kg" step="0.01" min="0.01" class="form-input" required value="<?= e($old['weight_kg']??'') ?>"></div>
      <div><label class="form-label">Unit</label>
        <select name="unit" class="form-input">
          <option value="kg">kg</option><option value="tonnes">tonnes</option><option value="bags">bags</option>
        </select></div>
    </div>
    <div><label class="form-label"><?= t('common.auto.description') ?></label><input type="text" name="description" value="<?= e($old['description']??'') ?>" class="form-input" maxlength="300" placeholder="Brief description of waste consignment"></div>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="form-label">From (Entity / Name) *</label><input type="text" name="from_name" value="<?= e($old['from_name']??'') ?>" class="form-input" required maxlength="200" placeholder="Generator / company name"></div>
      <div><label class="form-label">To (Entity / Name) *</label><input type="text" name="to_name" value="<?= e($old['to_name']??'') ?>" class="form-input" required maxlength="200" placeholder="Transporter / facility"></div>
    </div>
    <div><label class="form-label"><?= t('common.auto.transfer_location') ?></label><input type="text" name="transfer_location" value="<?= e($old['transfer_location']??'') ?>" class="form-input" maxlength="200" placeholder="Where handover takes place"></div>
    <div><label class="form-label">Notes</label><textarea name="transfer_notes" rows="2" class="form-input"><?= e($old['transfer_notes']??'') ?></textarea></div>
    <div class="flex justify-end gap-3"><a href="/custody" class="btn-secondary">Cancel</a><button type="submit" class="btn-primary">Create</button></div>
  </form>
</div>
