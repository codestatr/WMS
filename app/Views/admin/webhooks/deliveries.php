<?php
$statusColors = ['delivered'=>'badge-success','failed'=>'badge-danger','pending'=>'badge-warning','delivering'=>'badge-info'];
?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/webhooks" class="text-muted hover:text-base">← Webhooks</a>
    <h2 class="text-xl font-bold text-brand-800">Deliveries - <?= e($webhook['name']) ?></h2>
    <span class="badge <?= $webhook['is_active']?'badge-success':'badge-neutral' ?> text-xs">
      <?= $webhook['is_active']?'Active':'Paused' ?>
    </span>
  </div>
  <p class="text-xs font-mono text-muted"><?= e($webhook['url']) ?></p>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($log)): ?>
      <div class="p-8 text-center text-muted">No delivery attempts yet.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr><th>Event</th><th>Status</th><th class="text-center">Attempts</th><th>HTTP</th><th>Created</th><th><?= t('common.auto.delivered') ?></th><th>Error</th><th><span class="sr-only">Retry</span></th></tr>
        </thead>
        <tbody>
          <?php foreach ($log as $d): ?>
            <tr>
              <td class="font-mono text-xs"><?= e($d['event']) ?></td>
              <td><span class="badge <?= $statusColors[$d['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst($d['status'])) ?></span></td>
              <td class="text-center text-sm"><?= (int)$d['attempts'] ?></td>
              <td class="text-sm <?= (int)($d['response_code']??0) >= 200 && (int)($d['response_code']??0) < 300 ? 'text-green-700':'text-red-600' ?>">
                <?= $d['response_code'] ? (int)$d['response_code'] : '-' ?>
              </td>
              <td class="text-xs text-muted"><?= e(substr($d['created_at'],0,16)) ?></td>
              <td class="text-xs text-muted"><?= $d['delivered_at'] ? e(substr($d['delivered_at'],0,16)) : '-' ?></td>
              <td class="text-xs text-red-600 max-w-xs">
                <span class="truncate block" title="<?= e($d['error_message']??'') ?>">
                  <?= e(mb_strimwidth($d['error_message']??'',0,50,'…')) ?>
                </span>
              </td>
              <td class="text-end">
                <?php if ($d['status']==='failed' && $gate?->allows('api_tokens.manage')): ?>
                  <form method="POST" action="/webhooks/<?= (int)$webhook['id'] ?>/deliveries/<?= (int)$d['id'] ?>/retry" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-link hover:underline">Retry</button>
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
