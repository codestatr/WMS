<?php
$statusClasses = [
    'pending' => 'badge-warning',
    'completed' => 'badge-success',
    'failed' => 'badge-danger',
    'reversed' => 'badge-neutral',
    'refunded' => 'badge-info',
];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div>
      <h2 class="text-xl font-bold text-brand-800">Payments</h2>
      <p class="text-sm text-muted"><?= t('common.auto.payment_receipts_and_transaction_history') ?></p>
    </div>
    <?php if ($gate?->allows('payments.record')): ?>
      <a href="/invoices" class="btn-primary text-sm"><?= t('common.auto.record_from_invoice') ?></a>
    <?php endif; ?>
  </div>

  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-40">
      <label for="q" class="form-label">Search</label>
      <input type="search" id="q" name="q" value="<?= e($filters['q'] ?? '') ?>" class="form-input" placeholder="Customer, invoice, reference">
    </div>
    <div>
      <label for="status" class="form-label">Status</label>
      <select id="status" name="status" class="form-input">
        <option value=""><?= t('common.auto.all_statuses') ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= ($filters['status'] ?? '') === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="method" class="form-label">Method</label>
      <select id="method" name="method" class="form-input">
        <option value=""><?= t('common.auto.all_methods') ?></option>
        <?php foreach ($methods as $method): ?>
          <option value="<?= e($method) ?>" <?= ($filters['method'] ?? '') === $method ? 'selected' : '' ?>><?= e(strtoupper(str_replace('_', ' ', $method))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="from" class="form-label">From</label>
      <input type="date" id="from" name="from" value="<?= e($filters['from'] ?? '') ?>" class="form-input">
    </div>
    <div>
      <label for="to" class="form-label">To</label>
      <input type="date" id="to" name="to" value="<?= e($filters['to'] ?? '') ?>" class="form-input">
    </div>
    <button type="submit" class="btn-primary">Filter</button>
    <?php if (array_filter($filters)): ?><a href="/payments" class="btn-secondary">Clear</a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('wallet', 'ui-icon text-4xl') ?><p class="mt-2">No payments found.</p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Date</th><th>Customer</th><th>Invoice</th><th>Amount</th><th>Method</th><th><?= t('common.auto.reference') ?></th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($result['data'] as $payment): ?>
            <tr>
              <td class="text-sm whitespace-nowrap"><?= e(substr($payment['received_at'] ?: $payment['created_at'], 0, 16)) ?></td>
              <td><div class="font-medium"><?= e($payment['customer_name']) ?></div><div class="text-xs text-muted"><?= e($payment['customer_phone']) ?></div></td>
              <td class="text-sm"><?php if ($payment['invoice_id']): ?><a href="/invoices/<?= (int)$payment['invoice_id'] ?>" class="text-link hover:underline"><?= e($payment['invoice_number']) ?></a><?php else: ?>-<?php endif; ?></td>
              <td class="font-mono text-sm"><?= format_money((int)$payment['amount_minor'], $payment['currency_code'] ?: $currency) ?></td>
              <td class="text-sm"><?= e(strtoupper(str_replace('_', ' ', $payment['method']))) ?></td>
              <td class="text-sm font-mono"><?= e($payment['provider_ref'] ?: '-') ?></td>
              <td><span class="badge <?= $statusClasses[$payment['status']] ?? 'badge-neutral' ?>"><?= e(ucfirst($payment['status'])) ?></span></td>
              <td><?php if ($payment['status'] === 'completed'): ?><a href="/invoices/receipts/<?= (int)$payment['id'] ?>" class="text-sm text-link hover:underline">Receipt</a><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php if ($result['last_page'] > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span>Showing <?= (($result['page'] - 1) * $result['per_page']) + 1 ?>–<?= min($result['page'] * $result['per_page'], $result['total']) ?> of <?= $result['total'] ?></span>
          <div class="flex gap-1">
            <?php for ($page = max(1, $result['page'] - 2); $page <= min($result['last_page'], $result['page'] + 2); $page++): ?>
              <a href="?page=<?= $page ?>&status=<?= urlencode($filters['status'] ?? '') ?>&method=<?= urlencode($filters['method'] ?? '') ?>" class="px-3 py-1 rounded border <?= $page === $result['page'] ? 'bg-brand-800 text-white border-brand-800' : 'border-surface hover:bg-surface-tint' ?>"><?= $page ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
