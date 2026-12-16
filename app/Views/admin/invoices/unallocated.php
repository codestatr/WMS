<?php /* Unallocated payments queue */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/invoices" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.unallocated_payments') ?></h2>
  </div>
  <p class="text-sm text-muted">Payments that could not be matched to a customer or invoice. Allocate manually with full audit trail.</p>

  <?php foreach (\App\Core\Session::getFlash() as $type => $msgs): ?>
    <?php foreach ($msgs as $m): ?>
      <div class="panel-tint text-sm <?= $type==='error'?'border-red-400 bg-red-50 text-red-800':'' ?>" role="alert"><?= e($m) ?></div>
    <?php endforeach; ?>
  <?php endforeach; ?>

  <?php if (empty($rows)): ?>
    <div class="card text-center py-8 text-muted"><?= ui_icon('check', 'ui-icon text-4xl') ?><p class="mt-2">No unallocated payments.</p></div>
  <?php else: ?>
    <div class="space-y-3">
      <?php foreach ($rows as $r): ?>
        <div class="card space-y-3">
          <div class="flex items-start justify-between flex-wrap gap-3">
            <div>
              <p class="font-semibold"><?= format_money((int)$r['amount_minor'], $currency) ?>
                <span class="badge badge-warning ms-2"><?= e(ucfirst($r['reason'])) ?></span>
              </p>
              <p class="text-xs text-muted">Via <?= e(wms_payment_method_label($r['provider'])) ?> · <?= e(substr($r['received_at']??'',0,10)) ?></p>
              <?php if ($r['raw_account_ref']): ?><p class="text-xs font-mono">Ref: <?= e($r['raw_account_ref']) ?></p><?php endif; ?>
              <?php if ($r['sender_msisdn']): ?><p class="text-xs font-mono">MSISDN: <?= e($r['sender_msisdn']) ?></p><?php endif; ?>
            </div>
          </div>
          <?php if ($gate?->allows('payments.record')): ?>
            <form method="POST" action="/invoices/unallocated/<?= (int)$r['id'] ?>/allocate"
                  class="flex flex-wrap gap-3 items-end border-t border-surface pt-3">
              <?= csrf_field() ?>
              <div>
                <label class="form-label text-xs">Customer ID *</label>
                <input type="number" name="customer_id" min="1" class="form-input w-28" required>
              </div>
              <div>
                <label class="form-label text-xs">Invoice ID (optional)</label>
                <input type="number" name="invoice_id" min="1" class="form-input w-28">
              </div>
              <div class="flex-1 min-w-40">
                <label class="form-label text-xs">Notes</label>
                <input type="text" name="notes" class="form-input" placeholder="Reason for allocation">
              </div>
              <button type="submit" class="btn-primary text-sm"><?= ui_icon('check') ?> Allocate</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
