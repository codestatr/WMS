<?php /* IoT Firmware Releases */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.firmware_releases') ?></h2>
  </div>

  <?php if ($gate?->allows('iot.manage')): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.publish_new_release') ?></h3>
      <form method="POST" action="/iot/firmware" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <div><label class="form-label text-xs">Version *</label><input type="text" name="version" class="form-input" required maxlength="30" placeholder="1.2.3"></div>
        <div><label class="form-label text-xs"><?= t('common.auto.device_type') ?></label>
          <select name="device_type_id" class="form-input">
            <option value=""><?= t('common.auto.all_types') ?></option>
            <?php foreach ($deviceTypes as $dt): ?><option value="<?= (int)$dt['id'] ?>"><?= e($dt['name']) ?></option><?php endforeach; ?>
          </select></div>
        <div class="col-span-2"><label class="form-label text-xs">Download URL *</label><input type="url" name="download_url" class="form-input" required placeholder="https://…/firmware.bin"></div>
        <div class="col-span-2"><label class="form-label text-xs"><?= t('common.auto.changelog') ?></label><textarea name="changelog" rows="2" class="form-input" maxlength="5000"></textarea></div>
        <div class="flex items-end gap-2 col-span-2">
          <label class="flex items-center gap-1 text-sm cursor-pointer"><input type="checkbox" name="is_critical" value="1"> <?= ui_icon('alert') ?> <?= t('common.auto.critical_update') ?></label>
          <button type="submit" class="btn-primary text-sm ms-auto">Publish</button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($releases)): ?>
      <div class="p-8 text-center text-muted">No firmware releases yet.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Version</th><th><?= t('common.auto.device_type') ?></th><th>Critical</th><th>Released</th><th><?= t('common.auto.changelog') ?></th></tr></thead>
        <tbody>
          <?php foreach ($releases as $r): ?>
            <tr>
              <td class="font-mono font-semibold"><?= e($r['version']) ?></td>
              <td class="text-sm text-muted"><?= e($r['device_type_name'] ?? 'All') ?></td>
              <td class="text-center"><?= $r['is_critical'] ? '<span class="badge badge-danger text-xs">Critical</span>' : '-' ?></td>
              <td class="text-xs text-muted"><?= e(substr($r['released_at']??$r['created_at'],0,10)) ?></td>
              <td class="text-xs text-muted max-w-xs">
                <span class="truncate block" title="<?= e($r['changelog']??'') ?>">
                  <?= e(mb_strimwidth($r['changelog']??'',0,80,'…')) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
