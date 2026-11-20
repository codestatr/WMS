<?php
$statusColors = ['active'=>'badge-success','inactive'=>'badge-neutral','maintenance'=>'badge-warning','decommissioned'=>'badge-danger'];
$ls = $latestState ?? [];
?>
<div class="space-y-5">
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div>
      <div class="flex items-center gap-3"><a href="/iot/devices" class="text-muted hover:text-base">← Devices</a></div>
      <h2 class="text-xl font-bold text-brand-800 mt-1"><?= e($device['name']) ?></h2>
      <p class="font-mono text-xs text-muted"><?= e($device['device_uid']) ?></p>
    </div>
    <div class="flex gap-2 flex-wrap">
      <?php if ($gate?->allows('iot.manage')): ?>
        <form method="POST" action="/iot/devices/<?= (int)$device['id'] ?>/status" class="flex gap-2">
          <?= csrf_field() ?>
          <select name="status" class="form-input text-sm">
            <?php foreach (['active','inactive','maintenance','decommissioned'] as $s): ?>
              <option value="<?= e($s) ?>" <?= $device['status']===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn-secondary text-sm">Update</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Live state strip -->
  <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
    <?php foreach ([
      ['Fill Level', ($ls['fill_level_pct']!==null?round((float)$ls['fill_level_pct']).'%':'-'), $ls['fill_level_pct']>=80?'text-red-600':'text-brand-800'],
      ['Battery',    ($ls['battery_pct']!==null?round((float)$ls['battery_pct']).'%':'-'), (float)($ls['battery_pct']??100)<20?'text-red-600':'text-brand-800'],
      ['Temperature',($ls['temperature_c']!==null?round((float)$ls['temperature_c']).'°C':'-'), 'text-brand-800'],
      ['Last Seen',  $ls['last_ts'] ? substr($ls['last_ts'],0,16) : '-', 'text-brand-800'],
    ] as [$lbl,$val,$cls]): ?>
      <div class="card text-center">
        <p class="text-xl font-bold <?= $cls ?>"><?= e((string)$val) ?></p>
        <p class="text-xs text-muted"><?= e($lbl) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <!-- Telemetry chart -->
    <div class="lg:col-span-2 card space-y-3">
      <div class="flex items-center justify-between">
        <h3 class="font-semibold text-sm">Fill Level - last 24 hours</h3>
        <a href="/api/v1/charts/iot/<?= (int)$device['id'] ?>?metric=fill_level_pct" class="text-xs text-link hover:underline">JSON</a>
      </div>
      <canvas id="fill-chart" height="80" aria-label="Fill level trend" role="img"></canvas>
    </div>

    <!-- Open alerts -->
    <div class="space-y-3">
      <?php if (!empty($openAlerts)): ?>
        <div class="card space-y-2">
          <h3 class="font-semibold text-sm text-red-600"><?= ui_icon('alert') ?> Open Alerts (<?= count($openAlerts) ?>)</h3>
          <?php foreach ($openAlerts as $a): ?>
            <div class="text-xs space-y-0.5">
              <p class="font-medium"><?= e($a['rule_name'] ?? $a['metric_field']) ?></p>
              <p class="text-muted"><?= e($a['message']) ?></p>
              <div class="flex gap-2">
                <?php if ($gate?->allows('iot.acknowledge_alerts')): ?>
                  <form method="POST" action="/iot/alerts/<?= (int)$a['id'] ?>/acknowledge" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-link hover:underline">Ack</button>
                  </form>
                  <form method="POST" action="/iot/alerts/<?= (int)$a['id'] ?>/resolve" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-green-700 hover:underline">Resolve</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Send command -->
      <?php if ($gate?->allows('iot.manage')): ?>
        <div class="card space-y-2">
          <h3 class="font-semibold text-sm"><?= t('common.auto.send_command') ?></h3>
          <form method="POST" action="/iot/devices/<?= (int)$device['id'] ?>/command" class="space-y-2">
            <?= csrf_field() ?>
            <select name="command_type" class="form-input text-sm">
              <?php foreach (['reboot','collect_now','calibrate','ping','update_firmware'] as $cmd): ?>
                <option value="<?= e($cmd) ?>"><?= e(ucwords(str_replace('_',' ',$cmd))) ?></option>
              <?php endforeach; ?>
            </select>
            <input type="text" name="payload" class="form-input text-sm" placeholder="Optional JSON payload">
            <button type="submit" class="btn-primary text-sm w-full">Send</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Recent readings -->
  <?php if (!empty($recent)): ?>
    <div class="card p-0 overflow-x-auto">
      <div class="px-4 py-3 border-b border-surface font-semibold text-sm">Recent Readings (last 10)</div>
      <table class="table-brand">
        <thead><tr><th><?= t('common.auto.timestamp') ?></th><th class="text-end">Fill %</th><th class="text-end">Temp °C</th><th class="text-end">Battery %</th></tr></thead>
        <tbody>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td class="font-mono text-xs"><?= e(substr($r['ts'],0,16)) ?></td>
              <td class="text-end text-sm"><?= $r['fill_level_pct']!==null?round((float)$r['fill_level_pct']).'%':'-' ?></td>
              <td class="text-end text-sm"><?= $r['temperature_c']!==null?round((float)$r['temperature_c']).'°':'-' ?></td>
              <td class="text-end text-sm"><?= $r['battery_pct']!==null?round((float)$r['battery_pct']).'%':'-' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script>
(function(){
  const data = <?= json_encode(array_map(fn($r) => [
    'h' => substr($r['hour'] ?? '',11,5),
    'v' => round((float)($r['avg_fill_level_pct'] ?? 0))
  ], array_reverse($hourlyTrend)), JSON_THROW_ON_ERROR) ?>;

  const canvas = document.getElementById('fill-chart');
  if (!canvas || !canvas.getContext || !data.length) return;
  const ctx = canvas.getContext('2d');
  const W = canvas.offsetWidth || 600; const H = canvas.height;
  canvas.width = W;
  const max = 100;
  const barW = Math.max(1, Math.floor(W / data.length) - 1);
  ctx.clearRect(0,0,W,H);
  data.forEach((d,i) => {
    const barH = Math.round((d.v / max) * (H - 8));
    const x = i * (barW + 1);
    const y = H - barH;
    const styles = getComputedStyle(document.documentElement);
    ctx.fillStyle = d.v >= 80 ? styles.getPropertyValue('--danger-text').trim() : d.v >= 60 ? styles.getPropertyValue('--warning-text').trim() : styles.getPropertyValue('--success-text').trim();
    ctx.fillRect(x, y, barW, barH);
  });
})();
</script>
