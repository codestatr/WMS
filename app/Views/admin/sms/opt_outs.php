<?php /* SMS opt-out list */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/sms" class="text-muted hover:text-base">← SMS Outbox</a>
    <h2 class="text-xl font-bold text-brand-800">SMS Opt-Outs</h2>
  </div>
  <p class="text-sm text-muted">
    These MSISDNs have replied STOP (or locale equivalent). No further SMS will be sent to them.
    Honour all opt-out requests immediately. [VERIFY] local data protection laws before contacting these numbers.
  </p>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($optOuts)): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('check', 'ui-icon text-4xl') ?>
        <p class="mt-2">No opt-outs recorded.</p>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th>MSISDN</th>
            <th><?= t('common.auto.opted_out') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($optOuts as $o): ?>
            <tr>
              <td class="font-mono text-sm"><?= e($o['msisdn']) ?></td>
              <td class="text-sm text-muted"><?= e(substr($o['opted_out_at'] ?? '', 0, 16)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
