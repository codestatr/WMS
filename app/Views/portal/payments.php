<?php /* Portal payment history */ ?>
<div class="space-y-4">
  <h1 class="text-xl font-bold text-brand-800"><?= t('common.auto.payment_history') ?></h1>

  <?php if (empty($payments)): ?>
    <div class="bg-white rounded-md border border-gray-200 p-10 text-center text-gray-400">
      <p class="mt-2 text-sm">No payments yet.</p>
    </div>
  <?php else: ?>
    <div class="bg-white rounded-md border border-gray-200 divide-y divide-gray-100">
      <?php foreach ($payments as $p): ?>
        <div class="px-4 py-3 flex items-center justify-between">
          <div>
            <p class="text-sm font-medium"><?= e(wms_payment_method_label($p['method'] ?? 'payment')) ?></p>
            <p class="text-xs text-gray-400"><?= e(date('d M Y H:i', strtotime($p['received_at'] ?? 'now'))) ?></p>
            <?php if ($p['provider_ref']): ?>
              <p class="text-xs font-mono text-gray-400"><?= e($p['provider_ref']) ?></p>
            <?php endif; ?>
          </div>
          <p class="font-bold text-green-700"><?= format_money((int)$p['amount_minor'], $p['currency_code']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
