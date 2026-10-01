<?php $isEdit = $vehicle !== null; $old = $old ?? ($vehicle ?? []); $errors = $errors ?? []; ?>
<div class="max-w-2xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/vehicles" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>
  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="POST" action="<?= $isEdit ? '/vehicles/'.(int)$vehicle['id'] : '/vehicles' ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>
    <div class="card space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php foreach ([
          ['registration','text','Registration *','',true],
          ['type','text','Type','truck',false],
          ['make','text','Make','',false],
          ['model','text','Model','',false],
          ['year','number','Year','',false],
          ['fuel_type','text','Fuel Type','',false],
          ['capacity_kg','number','Capacity (kg)','',false],
          ['capacity_m3','number','Capacity (m³)','',false],
          ['insurance_expiry','date','Insurance Expiry','',false],
          ['inspection_expiry','date','Inspection Expiry','',false],
        ] as [$n,$t,$l,$ph,$req]):?>
          <div>
            <label for="vf_<?= $n ?>" class="form-label"><?= e($l) ?></label>
            <input type="<?= $t ?>" id="vf_<?= $n ?>" name="<?= $n ?>" value="<?= e($old[$n] ?? '') ?>"
                   placeholder="<?= e($ph) ?>"
                   class="form-input <?= !empty($errors[$n]) ? 'border-red-500' : '' ?>"
                   <?= $req ? 'required' : '' ?>
                   <?= in_array($t,['number']) ? 'min="0" step="any"' : '' ?>>
            <?php if (!empty($errors[$n])): ?><p class="form-error"><?= e($errors[$n][0]) ?></p><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if ($isEdit): ?>
        <div>
          <label for="vf_status" class="form-label"><?= te('common.status') ?: 'Status' ?></label>
          <select id="vf_status" name="status" class="form-input">
            <?php foreach (['active','maintenance','retired'] as $s): ?>
              <option value="<?= e($s) ?>" <?= ($old['status'] ?? 'active') === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div>
        <label for="vf_notes" class="form-label">Notes</label>
        <textarea id="vf_notes" name="notes" rows="2" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
      </div>
    </div>
    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="<?= $isEdit ? '/vehicles/'.(int)$vehicle['id'] : '/vehicles' ?>" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
