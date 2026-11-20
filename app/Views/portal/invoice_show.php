<?php
$statusColors = ['sent'=>'badge-info','overdue'=>'badge-danger','paid'=>'badge-success','partially_paid'=>'badge-warning'];
$isPaid = in_array($invoice['status'], ['paid'], true);
$canPay = in_array($invoice['status'], ['sent','overdue','partially_paid'], true);
$balance = (int)$invoice['total_minor'] - (int)$invoice['paid_minor'];
?>
<div class="space-y-5">
  <div class="flex items-center justify-between flex-wrap gap-3">
    <div class="flex items-center gap-3">
      <a href="/portal/invoices" class="text-gray-500 hover:text-brand-800">← Invoices</a>
      <h1 class="text-xl font-bold text-brand-800"><?= e($invoice['invoice_number']) ?></h1>
      <span class="badge <?= $statusColors[$invoice['status']] ?? 'badge-neutral' ?>">
        <?= e(ucfirst(str_replace('_',' ',$invoice['status']))) ?>
      </span>
    </div>
    <?php if ($invoice['tax_invoice_ref']): ?>
      <span class="text-xs text-green-700 bg-green-50 rounded px-2 py-1">eTIMS: <?= e($invoice['tax_invoice_ref']) ?></span>
    <?php endif; ?>
  </div>

  <!-- Invoice detail card -->
  <div class="bg-white rounded-md border border-gray-200 overflow-hidden">
    <div class="p-5 space-y-4">
      <div class="grid grid-cols-2 gap-4 text-sm">
        <div><p class="text-gray-400 text-xs">Issued</p><p><?= e(date('d M Y', strtotime($invoice['issued_at'] ?? 'now'))) ?></p></div>
        <div><p class="text-gray-400 text-xs">Due</p><p class="<?= $invoice['status']==='overdue'?'text-red-600 font-medium':'' ?>"><?= e(date('d M Y', strtotime($invoice['due_date'] ?? $invoice['issued_at'] ?? 'now'))) ?></p></div>
      </div>

      <!-- Line items -->
      <?php if (!empty($items)): ?>
        <table class="w-full text-sm">
          <thead><tr class="border-b border-gray-100"><th class="text-left py-2 font-medium text-gray-500 text-xs"><?= t('common.auto.description') ?></th><th class="text-right py-2 font-medium text-gray-500 text-xs">Amount</th></tr></thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr class="border-b border-gray-50">
                <td class="py-2"><?= e($item['description'] ?? '') ?></td>
                <td class="py-2 text-right"><?= format_money((int)$item['total_minor'], $invoice['currency_code']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr><td class="pt-3 font-semibold">Total</td><td class="pt-3 text-right font-bold text-lg"><?= format_money((int)$invoice['total_minor'], $invoice['currency_code']) ?></td></tr>
            <?php if ((int)$invoice['paid_minor'] > 0): ?>
              <tr><td class="text-green-700 text-sm">Paid</td><td class="text-right text-green-700 text-sm"><?= format_money((int)$invoice['paid_minor'], $invoice['currency_code']) ?></td></tr>
              <tr><td class="font-semibold">Balance</td><td class="text-right font-bold <?= $balance > 0 ? 'text-red-600' : 'text-green-700' ?>"><?= format_money($balance, $invoice['currency_code']) ?></td></tr>
            <?php endif; ?>
          </tfoot>
        </table>
      <?php endif; ?>
    </div>
  </div>

  <!-- Pay now -->
  <?php if ($canPay && $balance > 0): ?>
    <div class="bg-white rounded-md border border-brand-200 p-5 space-y-3">
      <h2 class="font-semibold text-sm">Pay Now via M-Pesa</h2>
      <form method="POST" action="/portal/invoices/<?= (int)$invoice['id'] ?>/pay" class="space-y-3" novalidate>
        <?= csrf_field() ?>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block text-xs text-gray-500 mb-1">Amount (<?= e($currency) ?>)</label>
            <input type="number" name="amount" step="0.01" min="0.01"
                   value="<?= number_format($balance / 100, 2, '.', '') ?>"
                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
                   required>
            <p class="text-xs text-gray-400 mt-1">Enter the amount you want to pay. Partial payments are accepted.</p>
          </div>
          <div>
            <label class="block text-xs text-gray-500 mb-1">M-Pesa Phone</label>
            <input type="tel" name="msisdn"
                   value="<?= e($customer['phone'] ?? '') ?>"
                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800">
          </div>
        </div>
        <button type="submit"
                class="w-full rounded-lg bg-green-700 text-white font-semibold py-2.5 text-sm
                       hover:bg-green-800 focus:outline-none focus:ring-2 focus:ring-green-700 focus:ring-offset-2">
          Send M-Pesa Prompt
        </button>
      </form>
    </div>
  <?php endif; ?>
</div>
