<?php
$statusColors = ['approved'=>'badge-success','needs_review'=>'badge-warning','machine_draft'=>'badge-neutral'];
$statusIcons  = ['approved'=>'check','needs_review'=>'eye','machine_draft'=>'info'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.notification_templates') ?></h2>
  </div>
  <div class="panel-tint border-amber-400 text-amber-900 text-sm">
    <?= ui_icon('info') ?> Templates marked <strong><?= t('common.auto.machine_draft') ?></strong> were AI-generated and require native-speaker review before use in production.
  </div>
  <form method="GET" class="card flex gap-3 items-end">
    <div>
      <label for="channel" class="form-label">Channel</label>
      <select id="channel" name="channel" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach (['email','sms','in_app','push'] as $ch): ?>
          <option value="<?= e($ch) ?>" <?= $channel === $ch ? 'selected' : '' ?>><?= e(ucfirst($ch)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
  </form>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($templates)): ?>
      <div class="p-8 text-center text-muted"><p><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Slug</th><th>Channel</th><th>Locale</th><th>Scope</th><th>Status</th><th><span class="sr-only">Edit</span></th></tr></thead>
        <tbody>
          <?php foreach ($templates as $tpl): ?>
            <tr>
              <td class="font-mono text-sm"><?= e($tpl['slug']) ?></td>
              <td class="text-sm"><?= e(ucfirst($tpl['channel'])) ?></td>
              <td class="text-sm"><?= e(strtoupper($tpl['locale_code'])) ?></td>
              <td class="text-xs text-muted"><?= $tpl['tenant_id'] ? 'Tenant' : 'Global' ?></td>
              <td>
                <span class="badge <?= $statusColors[$tpl['status']] ?? 'badge-neutral' ?>">
                  <?= ui_icon($statusIcons[$tpl['status']] ?? 'info') ?>
                  <?= e(ucwords(str_replace('_',' ',$tpl['status']))) ?>
                </span>
              </td>
              <td class="text-end">
                <?php if ($gate?->allows('settings.manage')): ?>
                  <a href="/notifications/templates/<?= (int)$tpl['id'] ?>/edit" class="text-sm text-link hover:underline"><?= te('action.edit') ?></a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
