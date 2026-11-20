<?php /* Admin: Reward rules */ ?>
<div class="space-y-4">
  <!-- Sub-nav -->
  <div class="flex items-center gap-4 text-sm flex-wrap">
    <h2 class="text-xl font-bold text-brand-800 me-4">Rewards</h2>
    <?php foreach (['/rewards/rules'=>'Rules','/rewards/catalogue'=>'Catalogue','/rewards/ledger'=>'Ledger','/rewards/redemptions'=>'Redemptions'] as $href=>$lbl): ?>
      <a href="<?= e($href) ?>" class="<?= str_starts_with($_SERVER['REQUEST_URI']??'',$href)?'font-semibold text-brand-800 border-b-2 border-brand-800':'text-muted hover:text-base' ?> pb-1"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>

  <?php if ($gate?->allows('rewards.manage')): ?>
    <!-- Add rule inline form -->
    <div class="card">
      <h3 class="font-semibold text-sm mb-3">Add Rule</h3>
      <form method="POST" action="/rewards/rules" class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3 items-end">
        <?= csrf_field() ?>
        <div class="col-span-2">
          <label class="form-label text-xs">Name *</label>
          <input type="text" name="name" class="form-input" required maxlength="150" placeholder="e.g. Collection bonus">
        </div>
        <div>
          <label class="form-label text-xs">Trigger Event *</label>
          <select name="trigger_event" class="form-input" required>
            <?php foreach ($triggerEvents as $val => $lbl): ?>
              <option value="<?= e($val) ?>"><?= e($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label text-xs">Points *</label>
          <input type="number" name="points_awarded" min="1" class="form-input" required value="10">
        </div>
        <div>
          <label class="form-label text-xs">Max / Period</label>
          <input type="number" name="max_per_period" min="0" class="form-input" placeholder="e.g. 100">
        </div>
        <div>
          <label class="form-label text-xs">Period (days)</label>
          <input type="number" name="period_days" min="0" class="form-input" placeholder="30">
        </div>
        <div class="flex items-end gap-2 col-span-2 md:col-span-4 lg:col-span-6">
          <label class="flex items-center gap-1 text-sm cursor-pointer">
            <input type="checkbox" name="is_active" value="1" checked> Active
          </label>
          <button type="submit" class="btn-primary text-sm ms-auto">Add Rule</button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <!-- Rules table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rules)): ?>
      <div class="p-8 text-center text-muted">No rules defined yet.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr><th>Name</th><th>Event</th><th class="text-end">Points</th><th><?= t('common.auto.period_cap') ?></th><th>Active</th><th><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rules as $rule): ?>
            <tr>
              <td class="font-medium text-sm"><?= e($rule['name']) ?></td>
              <td><span class="badge badge-info text-xs"><?= e($triggerEvents[$rule['trigger_event']] ?? $rule['trigger_event']) ?></span></td>
              <td class="text-end font-bold text-brand-800"><?= number_format((int)$rule['points_awarded']) ?></td>
              <td class="text-xs text-muted">
                <?= $rule['max_per_period'] ? number_format((int)$rule['max_per_period']).' / '.$rule['period_days'].'d' : '-' ?>
              </td>
              <td>
                <span class="badge <?= $rule['is_active'] ? 'badge-success' : 'badge-neutral' ?> text-xs">
                  <?= $rule['is_active'] ? 'Active' : 'Off' ?>
                </span>
              </td>
              <td class="text-end">
                <?php if ($gate?->allows('rewards.manage')): ?>
                  <button type="button" class="text-xs text-link hover:underline"
                          onclick="editRule(<?= htmlspecialchars(json_encode($rule),ENT_QUOTES) ?>)">Edit</button>
                  <form method="POST" action="/rewards/rules/<?= (int)$rule['id'] ?>/delete" class="inline ms-2">
                    <?= csrf_field() ?>
                    <button class="text-xs text-red-600 hover:underline"
                            data-confirm="Delete rule '<?= e($rule['name']) ?>'?"><?= te('action.delete') ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<!-- Edit rule modal -->
<dialog id="edit-rule-modal" class="rounded-md shadow-sm p-6 w-full max-w-md backdrop:bg-black/40">
  <h3 class="font-semibold mb-4"><?= t('common.auto.edit_rule') ?></h3>
  <form method="POST" id="edit-rule-form" class="space-y-3">
    <?= csrf_field() ?>
    <input type="hidden" name="_method" value="PUT">
    <div><label class="form-label">Name</label><input type="text" name="name" class="form-input" required maxlength="150" id="er_name"></div>
    <div><label class="form-label">Event</label>
      <select name="trigger_event" class="form-input" id="er_event">
        <?php foreach ($triggerEvents as $v => $l): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?>
      </select></div>
    <div class="grid grid-cols-3 gap-3">
      <div><label class="form-label text-xs">Points</label><input type="number" name="points_awarded" min="1" class="form-input" id="er_pts" required></div>
      <div><label class="form-label text-xs">Max</label><input type="number" name="max_per_period" min="0" class="form-input" id="er_max"></div>
      <div><label class="form-label text-xs">Days</label><input type="number" name="period_days" min="0" class="form-input" id="er_days"></div>
    </div>
    <label class="flex items-center gap-2 text-sm cursor-pointer">
      <input type="checkbox" name="is_active" value="1" id="er_active"> Active
    </label>
    <div class="flex justify-end gap-3 pt-2">
      <button type="button" onclick="document.getElementById('edit-rule-modal').close()" class="btn-secondary">Cancel</button>
      <button type="submit" class="btn-primary">Save</button>
    </div>
  </form>
</dialog>
<script>
function editRule(rule) {
  const f = document.getElementById('edit-rule-form');
  f.action = '/rewards/rules/' + rule.id;
  document.getElementById('er_name').value  = rule.name;
  document.getElementById('er_event').value = rule.trigger_event;
  document.getElementById('er_pts').value   = rule.points_awarded;
  document.getElementById('er_max').value   = rule.max_per_period || '';
  document.getElementById('er_days').value  = rule.period_days || '';
  document.getElementById('er_active').checked = !!parseInt(rule.is_active);
  document.getElementById('edit-rule-modal').showModal();
}
</script>
