<?php /* IoT Dead Letters */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/iot/devices" class="text-muted hover:text-base">← Devices</a>
    <h2 class="text-xl font-bold text-brand-800">Dead Letter Queue (<?= $total ?>)</h2>
  </div>
  <p class="text-sm text-muted">Telemetry readings that could not be processed. Review and retry, or discard.</p>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('check', 'ui-icon text-4xl') ?>
        <p class="mt-2">Dead letter queue is empty.</p>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Device</th><th>Error</th><th>Retries</th><th>Received</th><th>Payload (preview)</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="text-sm font-medium"><?= e($r['device_name'] ?? '#'.$r['device_id']) ?><br><span class="font-mono text-xs text-muted"><?= e($r['device_uid']??'') ?></span></td>
              <td class="text-xs text-red-600 max-w-xs"><span class="truncate block" title="<?= e($r['error_message']??'') ?>"><?= e(mb_strimwidth($r['error_message']??'',0,60,'…')) ?></span></td>
              <td class="text-center text-sm"><?= (int)($r['retry_count']??0) ?></td>
              <td class="text-xs text-muted"><?= e(substr($r['created_at'],0,16)) ?></td>
              <td class="font-mono text-xs text-muted max-w-xs"><span class="truncate block"><?= e(mb_strimwidth($r['raw_payload']??'',0,60,'…')) ?></span></td>
              <td class="text-end">
                <form method="POST" action="/iot/dead-letters/<?= (int)$r['id'] ?>/retry" class="inline">
                  <?= csrf_field() ?>
                  <button class="text-xs text-link hover:underline">Retry</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex justify-between text-sm text-muted flex-wrap gap-2">
          <span><?= $total ?> entries</span>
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
