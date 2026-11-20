<?php /* EPR report creation form */ ?>
<div class="max-w-xl space-y-4">
  <div class="flex items-center gap-3"><a href="/epr/reports" class="text-muted hover:text-base">← Reports</a><h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.new_epr_report') ?></h2></div>
  <form method="POST" action="/epr/reports" class="card space-y-4">
    <?= csrf_field() ?>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="form-label">Producer *</label>
        <select name="producer_id" class="form-input" required>
          <option value="">- Select -</option>
          <?php foreach ($producers as $p): ?><option value="<?= (int)$p['id'] ?>" <?= $preProducerId===(int)$p['id']?'selected':'' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div><label class="form-label">Year *</label>
        <select name="reporting_year" class="form-input" required>
          <?php foreach (range(date('Y'), date('Y')-4) as $y): ?><option value="<?= $y ?>"><?= $y ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <div><label class="form-label"><?= t('common.auto.reporting_period') ?></label>
      <select name="reporting_period" class="form-input">
        <option value="annual">Annual</option><option value="Q1">Q1</option><option value="Q2">Q2</option><option value="Q3">Q3</option><option value="Q4">Q4</option>
      </select></div>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="form-label">Obligation (tonnes) <span class="text-xs text-muted">[VERIFY]</span></label><input type="number" name="obligation_tonnes" step="0.001" min="0" class="form-input" value="0"></div>
      <div><label class="form-label">Collected (tonnes)</label><input type="number" name="collected_tonnes" step="0.001" min="0" class="form-input" value="0"></div>
    </div>
    <div class="grid grid-cols-2 gap-4">
      <div><label class="form-label">Recycled (tonnes)</label><input type="number" name="recycled_tonnes" step="0.001" min="0" class="form-input" value="0"></div>
      <div><label class="form-label">Recovered (tonnes)</label><input type="number" name="recovered_tonnes" step="0.001" min="0" class="form-input" value="0"></div>
    </div>
    <div><label class="form-label"><?= t('common.auto.waste_categories_covered') ?></label><input type="text" name="waste_categories" class="form-input" placeholder="e.g. Plastics, E-waste"></div>
    <div><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-input"></textarea></div>
    <div class="flex justify-end gap-3"><a href="/epr/reports" class="btn-secondary">Cancel</a><button type="submit" class="btn-primary"><?= t('common.auto.create_draft') ?></button></div>
  </form>
</div>
