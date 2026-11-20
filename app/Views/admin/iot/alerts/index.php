<?php
$sevColors  = ['info'=>'badge-info','warning'=>'badge-warning','critical'=>'badge-danger'];
$statColors = ['open'=>'badge-danger','acknowledged'=>'badge-warning','resolved'=>'badge-success'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800">
      IoT Alerts
      <?php if ($openCount > 0): ?>
        <span class="badge badge-danger ms-2"><?= $openCount ?> open</span>
      <?php endif; ?>
    </h2>
  </div>

  <!-- Filter tabs -->
  <div class="flex gap-2 text-sm flex-wrap">
    <?php foreach (['open'=>'Open','acknowledged'=>'Acknowledged','resolved'=>'Resolved',''=>'All'] as $v=>$l): ?>
      <a href="/iot/alerts<?= $v ? '?status='.$v : '' ?>"
         class="px-3 py-1 rounded-sm border <?= $filter===$v?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>">
        <?= e($l) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-10 text-center text-muted">
        <?= ui_icon('check', 'ui-icon text-4xl') ?>
        <p class="mt-2"><?= t('common.auto.no_alerts') ?><?= $filter ? ' with status "'.e($filter).'"' : '' ?>.</p>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Device</th><th>Rule</th><th>Metric</th><th>Value → Threshold</th><th>Severity</th><th>Status</th><th>Time</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $a): ?>
            <tr>
              <td>
                <a href="/iot/devices/<?= (int)$a['device_id'] ?>" class="text-link hover:underline text-sm">
                  <?= e($a['device_name'] ?? '#'.$a['device_id']) ?>
                </a>
                <p class="font-mono text-xs text-muted"><?= e($a['device_uid'] ?? '') ?></p>
              </td>
              <td class="text-sm"><?= e($a['rule_name'] ?? '-') ?></td>
              <td class="font-mono text-xs"><?= e($a['metric_field']) ?></td>
              <td class="text-sm">
                <span class="font-bold"><?= round((float)$a['triggered_value'],1) ?></span>
                <span class="text-muted">→ <?= round((float)$a['threshold_value'],1) ?></span>
              </td>
              <td><span class="badge <?= $sevColors[$a['severity']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst($a['severity'])) ?></span></td>
              <td><span class="badge <?= $statColors[$a['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst($a['status'])) ?></span></td>
              <td class="text-xs text-muted"><?= e(substr($a['created_at'],0,16)) ?></td>
              <td class="text-end">
                <?php if ($a['status']==='open' && $gate?->allows('iot.acknowledge_alerts')): ?>
                  <form method="POST" action="/iot/alerts/<?= (int)$a['id'] ?>/acknowledge" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-link hover:underline">Ack</button>
                  </form>
                <?php endif; ?>
                <?php if ($a['status']!=='resolved' && $gate?->allows('iot.acknowledge_alerts')): ?>
                  <form method="POST" action="/iot/alerts/<?= (int)$a['id'] ?>/resolve" class="inline ms-2">
                    <?= csrf_field() ?>
                    <button class="text-xs text-green-700 hover:underline">Resolve</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex justify-between text-sm text-muted flex-wrap gap-2">
          <span><?= $total ?> alerts</span>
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
