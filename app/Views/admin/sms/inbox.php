<?php /* SMS Inbox - inbound MO messages */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/sms" class="text-muted hover:text-base">← SMS Outbox</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.sms_inbox') ?></h2>
  </div>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('message', 'ui-icon text-4xl') ?>
        <p class="mt-2"><?= te('general.no_results') ?></p>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th>MSISDN</th>
            <th>Body</th>
            <th>Keyword</th>
            <th><?= t('common.auto.processed') ?></th>
            <th>Received</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $sms): ?>
            <tr>
              <td class="font-mono text-sm"><?= e($sms['msisdn']) ?></td>
              <td class="text-sm max-w-sm">
                <span class="truncate block" title="<?= e($sms['body']) ?>">
                  <?= e(mb_strimwidth($sms['body'] ?? '', 0, 80, '…')) ?>
                </span>
              </td>
              <td>
                <?php if ($sms['keyword']): ?>
                  <span class="badge badge-info font-mono text-xs"><?= e(strtoupper($sms['keyword'])) ?></span>
                <?php else: ?>
                  <span class="text-muted text-xs">-</span>
                <?php endif; ?>
              </td>
              <td class="text-center">
                <span class="badge <?= $sms['processed'] ? 'badge-success' : 'badge-warning' ?>">
                  <?= ui_icon($sms['processed'] ? 'check' : 'clock') ?>
                  <?= $sms['processed'] ? 'Yes' : 'Pending' ?>
                </span>
              </td>
              <td class="text-xs text-muted"><?= e(substr($sms['received_at'] ?? '', 0, 16)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span><?= te('pagination.showing', [':from' => ($page-1)*$per_page+1, ':to' => min($page*$per_page,$total), ':total' => $total]) ?></span>
          <div class="flex gap-1">
            <?php for ($p = max(1,$page-2); $p <= min($last_page,$page+2); $p++): ?>
              <a href="?page=<?= $p ?>"
                 class="px-3 py-1 rounded border <?= $p===$page ? 'bg-brand-800 text-white border-brand-800' : 'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
