<?php
$statusColors = ['active'=>'badge-success','inactive'=>'badge-neutral','maintenance'=>'badge-warning','decommissioned'=>'badge-danger'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.iot_devices') ?></h2>
    <div class="flex gap-2">
      <?php if ($gate?->allows('iot.manage')): ?>
        <button type="button" onclick="document.getElementById('register-form').classList.toggle('hidden')"
                class="btn-primary text-sm">+ Register Device</button>
        <form method="POST" action="/iot/rollup"><?= csrf_field() ?>
          <button class="btn-secondary text-sm"><?= ui_icon('refresh') ?> Roll-up</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Register form -->
  <?php if ($gate?->allows('iot.manage')): ?>
    <div id="register-form" class="card hidden space-y-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.register_new_device') ?></h3>
      <form method="POST" action="/iot/devices" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <div><label class="form-label text-xs">Name *</label><input type="text" name="name" class="form-input" required maxlength="150"></div>
        <div><label class="form-label text-xs">Device UID *</label><input type="text" name="device_uid" class="form-input" required maxlength="100" placeholder="hw serial or MAC"></div>
        <div class="col-span-2 flex justify-end"><button type="submit" class="btn-primary text-sm">Register</button></div>
      </form>
    </div>
  <?php endif; ?>

  <!-- Filter -->
  <div class="flex gap-2 text-sm flex-wrap">
    <?php foreach (['' => 'All', 'active'=>'Active','inactive'=>'Inactive','maintenance'=>'Maintenance'] as $v=>$l): ?>
      <a href="/iot/devices<?= $v ? '?status='.$v : '' ?>"
         class="px-3 py-1 rounded-sm border <?= $filter===$v?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>">
        <?= e($l) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($devices)): ?>
      <div class="p-10 text-center text-muted">
        <?= ui_icon('signal', 'ui-icon text-4xl') ?>
        <p class="mt-2">No devices registered.</p>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Device</th><th>UID</th><th class="text-center">Fill</th><th class="text-center">Battery</th><th><?= t('common.auto.last_seen') ?></th><th>Status</th><th class="text-center">Alerts</th><th><span class="sr-only">View</span></th></tr></thead>
        <tbody>
          <?php foreach ($devices as $d): ?>
            <?php
            $fill    = $d['fill_level_pct'];
            $batt    = $d['battery_pct'];
            $lastSeen = $d['last_ts'] ?? $d['last_seen_at'] ?? null;
            $minutesSince = $lastSeen ? round((time() - strtotime($lastSeen)) / 60) : null;
            $isStale = $minutesSince !== null && $minutesSince > 60;
            ?>
            <tr>
              <td>
                <a href="/iot/devices/<?= (int)$d['id'] ?>" class="font-medium text-link hover:underline">
                  <?= ui_icon('signal') ?> <?= e($d['name']) ?>
                </a>
                <?php if ($d['type_name']): ?><p class="text-xs text-muted"><?= e($d['type_name']) ?></p><?php endif; ?>
              </td>
              <td class="font-mono text-xs text-muted"><?= e($d['device_uid']) ?></td>
              <td class="text-center">
                <?php if ($fill !== null): ?>
                  <div class="flex items-center justify-center gap-1">
                    <div class="w-10 bg-gray-200 rounded-sm h-2">
                      <div class="<?= $fill>=80?'bg-red-500':($fill>=60?'bg-yellow-400':'bg-green-500') ?> h-2 rounded-sm"
                           style="width:<?= min(100,(int)$fill) ?>%"></div>
                    </div>
                    <span class="text-xs <?= $fill>=80?'text-red-600':'' ?>"><?= round((float)$fill) ?>%</span>
                  </div>
                <?php else: ?><span class="text-xs text-muted">-</span><?php endif; ?>
              </td>
              <td class="text-center text-xs <?= $batt!==null&&$batt<20?'text-red-600 font-medium':'' ?>">
                <?= $batt !== null ? round((float)$batt).'%' : '-' ?>
              </td>
              <td class="text-xs <?= $isStale?'text-red-600':'text-muted' ?>">
                <?= $lastSeen ? e(substr($lastSeen,0,16)) : '-' ?>
                <?= $isStale ? ' (offline)' : '' ?>
              </td>
              <td><span class="badge <?= $statusColors[$d['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst($d['status'])) ?></span></td>
              <td class="text-center">
                <?php if ((int)$d['open_alerts'] > 0): ?>
                  <span class="badge badge-danger text-xs"><?= (int)$d['open_alerts'] ?></span>
                <?php else: ?>
                  <span class="text-muted text-xs">-</span>
                <?php endif; ?>
              </td>
              <td class="text-end"><a href="/iot/devices/<?= (int)$d['id'] ?>" class="text-sm text-link hover:underline">Details</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex justify-between items-center text-sm text-muted flex-wrap gap-2">
          <span><?= $total ?> devices</span>
          <div class="flex gap-1">
            <?php for ($p=max(1,$page-2);$p<=min($last_page,$page+2);$p++): ?>
              <a href="?page=<?= $p ?>" class="px-3 py-1 rounded border <?= $p===$page?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
