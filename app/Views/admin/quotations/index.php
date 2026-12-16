<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-3">
    <div>
      <h2 class="text-xl font-bold text-brand-800">Quotations</h2>
      <p class="text-sm text-muted mt-1">Prepare and email quotations to customers or new prospects.</p>
    </div>
    <?php if ($gate?->allows('invoices.create')): ?>
      <a href="/quotations/create" class="btn-primary text-sm">+ New quotation</a>
    <?php endif; ?>
  </div>

  <div class="card p-0 overflow-x-auto">
    <table class="table-brand text-sm w-full">
      <thead><tr><th>Quote</th><th>Recipient</th><th>Email</th><th>Total</th><th>Status</th><th>Valid until</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($quotations as $quote): ?>
          <tr>
            <td class="font-mono"><a class="text-link hover:underline" href="/quotations/<?= (int) $quote['id'] ?>"><?= e($quote['quote_number'] ?? ('Quote #' . $quote['id'])) ?></a></td>
            <td><?= e($quote['prospect_name']) ?></td>
            <td><?= e($quote['prospect_email']) ?></td>
            <td class="font-mono"><?= format_money((int) $quote['total_minor'], $quote['currency_code']) ?></td>
            <td><span class="badge <?= $quote['status'] === 'sent' ? 'badge-info' : ($quote['status'] === 'draft' ? 'badge-neutral' : 'badge-success') ?>"><?= e(ucfirst($quote['status'])) ?></span></td>
            <td><?= e($quote['valid_until'] ?: '—') ?></td>
            <td><a href="/quotations/<?= (int) $quote['id'] ?>" class="text-link hover:underline">View</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$quotations): ?><tr><td colspan="7" class="text-center text-muted py-8">No quotations yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
