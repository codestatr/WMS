<?php
$sc = ['draft'=>'badge-neutral','sent'=>'badge-info','partially_paid'=>'badge-warning',
       'paid'=>'badge-success','overdue'=>'badge-danger','void'=>'badge-neutral'];
$canRecord = $gate?->allows('payments.record') && !in_array($invoice['status'],['paid','void']);
?>
<div class="max-w-3xl space-y-6">
  <!-- Header -->
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div>
      <nav class="text-sm text-muted mb-1"><a href="/invoices" class="hover:text-primary">Invoices</a> / <span><?= e($invoice['invoice_number']) ?></span></nav>
      <h2 class="text-xl font-bold text-brand-800"><?= e($invoice['invoice_number']) ?></h2>
      <span class="badge <?= $sc[$invoice['status']]??'badge-neutral' ?> mt-1">
        <?= e(ucwords(str_replace('_',' ',$invoice['status']))) ?>
      </span>
    </div>
    <div class="flex gap-2 flex-wrap">
      <a href="/invoices/<?= (int)$invoice['id'] ?>/pdf" target="_blank" rel="noopener" class="btn-secondary text-sm">
        <?= ui_icon('printer') ?> Print / Save PDF
      </a>
      <?php if ($invoice['status']==='draft' && $gate?->allows('invoices.create')): ?>
        <form method="POST" action="/invoices/<?= (int)$invoice['id'] ?>/send" class="inline">
          <?= csrf_field() ?><button type="submit" class="btn-primary text-sm"><?= ui_icon('file') ?> Send</button>
        </form>
      <?php endif; ?>
      <?php if (!in_array($invoice['status'],['void','paid']) && $gate?->allows('invoices.void')): ?>
        <button type="button" class="btn-secondary text-sm" onclick="document.getElementById('void-form').classList.toggle('hidden')"><?= ui_icon('close') ?> Void</button>
      <?php endif; ?>
    </div>
  </div>

  <!-- Invoice details -->
  <div class="card">
    <dl class="grid grid-cols-2 sm:grid-cols-3 gap-x-8 gap-y-3 text-sm">
      <?php foreach ([
        ['Customer', e($invoice['customer_name']??'-')],
        ['Issued',   substr($invoice['issued_at']??'-',0,10)],
        ['Due Date', substr($invoice['due_date']??'-',0,10)],
        ['Billing Period', ($invoice['billing_period_start']?substr($invoice['billing_period_start'],0,10):'').' → '.($invoice['billing_period_end']?substr($invoice['billing_period_end'],0,10):'') ?: '-'],
        ['Locale',   strtoupper($invoice['locale']??'en')],
      ] as [$l,$v]):?>
        <div><dt class="text-muted"><?= $l ?></dt><dd class="font-medium"><?= $v ?></dd></div>
      <?php endforeach; ?>
    </dl>
  </div>

  <!-- Line items -->
  <div class="card p-0">
    <table class="table-brand">
      <thead><tr><th><?= t('common.auto.description') ?></th><th class="text-end">Qty</th><th class="text-end"><?= t('common.auto.unit_price') ?></th><th class="text-end">Tax</th><th class="text-end">Total</th></tr></thead>
      <tbody>
        <?php foreach ($items as $item): ?>
          <tr>
            <td class="text-sm"><?= e($item['description']) ?></td>
            <td class="text-end text-sm"><?= number_format((float)$item['quantity'],3) ?></td>
            <td class="text-end font-mono text-sm"><?= format_money((int)$item['unit_price_minor'],$currency) ?></td>
            <td class="text-end font-mono text-sm"><?= $item['tax_minor']>0 ? format_money((int)$item['tax_minor'],$currency) : '-' ?></td>
            <td class="text-end font-mono text-sm font-semibold"><?= format_money((int)$item['total_minor'],$currency) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr class="border-t-2 border-brand-800">
          <td colspan="4" class="text-end font-semibold text-sm py-2">Subtotal</td>
          <td class="text-end font-mono text-sm"><?= format_money((int)$invoice['subtotal_minor'],$currency) ?></td>
        </tr>
        <?php if ($invoice['tax_minor']>0): ?>
          <tr><td colspan="4" class="text-end text-sm py-1">Tax</td><td class="text-end font-mono text-sm"><?= format_money((int)$invoice['tax_minor'],$currency) ?></td></tr>
        <?php endif; ?>
        <tr class="bg-brand-50">
          <td colspan="4" class="text-end font-bold py-2">Total</td>
          <td class="text-end font-mono font-bold text-brand-800"><?= format_money((int)$invoice['total_minor'],$currency) ?></td>
        </tr>
        <tr>
          <td colspan="4" class="text-end text-sm py-1 text-green-700">Paid</td>
          <td class="text-end font-mono text-sm text-green-700"><?= format_money((int)$invoice['paid_minor'],$currency) ?></td>
        </tr>
        <tr>
          <td colspan="4" class="text-end font-semibold py-1"><?= t('common.auto.balance_due') ?></td>
          <td class="text-end font-mono font-bold <?= ((int)$invoice['total_minor']-(int)$invoice['paid_minor'])>0?'text-red-600':'' ?>">
            <?= format_money(max(0,(int)$invoice['total_minor']-(int)$invoice['paid_minor']),$currency) ?>
          </td>
        </tr>
      </tfoot>
    </table>
  </div>

  <!-- Void form -->
  <form id="void-form" method="POST" action="/invoices/<?= (int)$invoice['id'] ?>/void" class="card space-y-3 hidden">
    <?= csrf_field() ?>
    <h3 class="font-semibold text-red-700"><?= t('common.auto.void_invoice') ?></h3>
    <div><label class="form-label text-xs">Reason *</label>
      <input type="text" name="reason" class="form-input" required placeholder="Reason for voiding…"></div>
    <button type="submit" class="btn-danger text-sm" data-confirm="Void this invoice? This cannot be undone."><?= ui_icon('close') ?> <?= t('common.auto.confirm_void') ?></button>
  </form>

  <!-- Record payment -->
  <?php if ($canRecord): ?>
    <div class="card space-y-4">
      <h3 class="font-semibold border-b border-surface pb-2"><?= t('common.auto.record_payment') ?></h3>
      <form method="POST" action="/invoices/<?= (int)$invoice['id'] ?>/pay" class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <?= csrf_field() ?>
        <div>
          <label class="form-label text-xs">Amount (<?= e($currency) ?> minor units) *</label>
          <input type="number" name="amount_minor" min="1" step="1"
                 value="<?= max(0,(int)$invoice['total_minor']-(int)$invoice['paid_minor']) ?>"
                 class="form-input" required>
        </div>
        <div>
          <label class="form-label text-xs">Method *</label>
          <select name="method" class="form-input" required>
            <option value="cash">Cash</option>
            <option value="bank_transfer"><?= t('common.auto.bank_transfer') ?></option>
            <option value="mpesa_daraja">M-Pesa</option>
            <option value="airtel_money"><?= t('common.auto.airtel_money') ?></option>
            <option value="other">Other</option>
          </select>
        </div>
        <div>
          <label class="form-label text-xs"><?= t('common.auto.provider_reference') ?></label>
          <input type="text" name="provider_ref" class="form-input" placeholder="Transaction ID">
        </div>
        <div>
          <label class="form-label text-xs">Notes</label>
          <input type="text" name="notes" class="form-input">
        </div>
        <div class="md:col-span-2">
          <button type="submit" class="btn-primary text-sm"><?= ui_icon('wallet') ?> <?= t('common.auto.record_payment') ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <!-- Payments history -->
  <?php if (!empty($payments)): ?>
    <div class="card p-0">
      <h3 class="font-semibold px-4 py-3 border-b border-surface"><?= t('common.auto.payment_history') ?></h3>
      <table class="table-brand text-sm">
        <thead><tr><th>Date</th><th>Method</th><th>Amount</th><th><?= t('common.auto.reference') ?></th><th><span class="sr-only">Receipt</span></th></tr></thead>
        <tbody>
          <?php foreach ($payments as $p): ?>
            <tr>
              <td><?= e(substr($p['received_at']??'',0,10)) ?></td>
              <td><?= e(ucwords(str_replace('_',' ',$p['method']??''))) ?></td>
              <td class="font-mono"><?= format_money((int)$p['amount_minor'],$currency) ?></td>
              <td class="font-mono text-xs"><?= e($p['provider_ref']??'-') ?></td>
              <td><a href="/invoices/receipts/<?= (int)$p['id'] ?>" target="_blank" class="text-link text-xs hover:underline"><?= ui_icon('printer') ?> Receipt</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
