<?php /* IoT Alert Rules management */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/iot/alerts" class="text-muted hover:text-base">← Alerts</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.alert_rules') ?></h2>
  </div>

  <?php if ($gate?->allows('iot.manage')): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.create_rule') ?></h3>
      <form method="POST" action="/iot/alert-rules" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <div class="col-span-2"><label class="form-label text-xs">Rule Name *</label><input type="text" name="name" class="form-input" required maxlength="150" placeholder="e.g. High fill level"></div>
        <div><label class="form-label text-xs">Device (blank = all)</label>
          <select name="device_id" class="form-input">
            <option value=""><?= t('common.auto.all_devices') ?></option>
            <?php foreach ($devices as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
          </select></div>
        <div><label class="form-label text-xs">Metric</label>
          <select name="metric_field" class="form-input">
            <?php foreach ($metrics as $m): ?><option value="<?= e($m) ?>"><?= e($m) ?></option><?php endforeach; ?>
          </select></div>
        <div><label class="form-label text-xs">Operator</label>
          <select name="condition_operator" class="form-input">
            <?php foreach (['>'=>'>','>='=>'≥','<'=>'<','<='=>'≤','=='=>'=','!='=>'≠'] as $v=>$l): ?><option value="<?= e($v) ?>"><?= e($l) ?></option><?php endforeach; ?>
          </select></div>
        <div><label class="form-label text-xs"><?= t('common.auto.threshold') ?></label><input type="number" name="threshold_value" step="0.1" class="form-input" required value="80"></div>
        <div><label class="form-label text-xs">Severity</label>
          <select name="severity" class="form-input">
            <?php foreach ($severities as $s): ?><option value="<?= e($s) ?>"><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
          </select></div>
        <div><label class="form-label text-xs">Cooldown (min)</label><input type="number" name="cooldown_minutes" class="form-input" value="60" min="0"></div>
        <div><label class="form-label text-xs"><?= t('common.auto.notify_email') ?></label><input type="email" name="notify_email" class="form-input" placeholder="Optional"></div>
        <div class="flex items-end col-span-2 md:col-span-4 justify-end">
          <button type="submit" class="btn-primary text-sm"><?= t('common.auto.create_rule') ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rules)): ?>
      <div class="p-8 text-center text-muted">No alert rules defined.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Name</th><th>Device</th><th>Metric</th><th><?= t('common.auto.condition') ?></th><th>Severity</th><th>Cooldown</th><th>Active</th><th><span class="sr-only">Delete</span></th></tr></thead>
        <tbody>
          <?php foreach ($rules as $r): ?>
            <tr>
              <td class="font-medium text-sm"><?= e($r['name']) ?></td>
              <td class="text-sm text-muted"><?= e($r['device_name'] ?? 'All') ?></td>
              <td class="font-mono text-xs"><?= e($r['metric_field']) ?></td>
              <td class="text-sm"><?= e($r['condition_operator']) ?> <?= round((float)$r['threshold_value'],1) ?></td>
              <td><span class="badge <?= ['info'=>'badge-info','warning'=>'badge-warning','critical'=>'badge-danger'][$r['severity']]??'badge-neutral' ?> text-xs"><?= e(ucfirst($r['severity'])) ?></span></td>
              <td class="text-sm"><?= (int)$r['cooldown_minutes'] ?>m</td>
              <td><span class="badge <?= $r['is_active']?'badge-success':'badge-neutral' ?> text-xs"><?= $r['is_active']?'On':'Off' ?></span></td>
              <td class="text-end">
                <?php if ($gate?->allows('iot.manage')): ?>
                  <form method="POST" action="/iot/alert-rules/<?= (int)$r['id'] ?>/delete" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-red-600 hover:underline" data-confirm="Delete rule?"><?= te('action.delete') ?></button>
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
