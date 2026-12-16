<?php $quotation = $quotation; ?>
<div class="max-w-3xl space-y-5">
  <div class="flex items-start justify-between gap-4 flex-wrap">
    <div>
      <nav class="text-sm text-muted mb-1"><a href="/quotations" class="hover:text-primary">Quotations</a> / <?= e($quotation['quote_number']) ?></nav>
      <h2 class="text-xl font-bold text-brand-800"><?= e($quotation['quote_number']) ?></h2>
      <span class="badge <?= $quotation['status'] === 'sent' ? 'badge-info' : 'badge-neutral' ?> mt-1"><?= e(ucfirst($quotation['status'])) ?></span>
    </div>
    <?php if ($quotation['status'] === 'draft' && $gate?->allows('invoices.create')): ?>
      <form method="POST" action="/quotations/<?= (int) $quotation['id'] ?>/send">
        <?= csrf_field() ?><button type="submit" class="btn-primary text-sm">Email quotation</button>
      </form>
    <?php endif; ?>
  </div>

  <section class="card grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
    <div><p class="text-muted">Prepared for</p><p class="font-medium"><?= e($quotation['prospect_name']) ?></p></div>
    <div><p class="text-muted">Email</p><p class="font-medium"><?= e($quotation['prospect_email']) ?></p></div>
    <div><p class="text-muted">Valid until</p><p class="font-medium"><?= e($quotation['valid_until'] ?: '—') ?></p></div>
    <?php if (!empty($quotation['email_queued_at'])): ?><div><p class="text-muted">Email queued</p><p class="font-medium"><?= e($quotation['email_queued_at']) ?></p></div><?php endif; ?>
  </section>

  <section class="card p-0 overflow-x-auto">
    <table class="table-brand text-sm w-full"><thead><tr><th>Description</th><th class="text-end">Qty</th><th class="text-end">Unit price</th><th class="text-end">Amount</th></tr></thead>
      <tbody><?php foreach ($items as $item): ?><tr>
        <td><?= e($item['description']) ?></td><td class="text-end"><?= number_format((float) $item['quantity'], 3) ?></td>
        <td class="text-end font-mono"><?= format_money((int) $item['unit_price_minor'], $quotation['currency_code']) ?></td>
        <td class="text-end font-mono"><?= format_money((int) $item['total_minor'], $quotation['currency_code']) ?></td>
      </tr><?php endforeach; ?></tbody>
      <tfoot><tr class="border-t-2 border-brand-800"><td colspan="3" class="text-end font-bold py-3">Total</td><td class="text-end font-mono font-bold text-brand-800"><?= format_money((int) $quotation['total_minor'], $quotation['currency_code']) ?></td></tr></tfoot>
    </table>
  </section>
  <?php if (!empty($quotation['message'])): ?><section class="card"><h3 class="font-semibold mb-2">Note</h3><p class="text-sm whitespace-pre-line"><?= e($quotation['message']) ?></p></section><?php endif; ?>
</div>
