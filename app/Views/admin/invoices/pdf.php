<?php
$statusLabel = ucwords(str_replace('_', ' ', (string) ($invoice['status'] ?? '')));
$balanceMinor = max(0, (int) ($invoice['total_minor'] ?? 0) - (int) ($invoice['paid_minor'] ?? 0));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Invoice <?= e($invoice['invoice_number']) ?></title>
  <style>
    @page { margin: 34px 38px; }
    body { font-family: DejaVu Sans, sans-serif; color: <?= e(theme_color('text')) ?>; font-size: 11px; }
    h1 { margin: 0 0 6px; font-size: 24px; }
    .meta { color: <?= e(theme_color('text-muted')) ?>; line-height: 1.7; }
    .status { display: inline-block; border: 1px solid <?= e(theme_color('input-border')) ?>; border-radius: 4px; padding: 4px 8px; font-size: 10px; }
    .section { margin-top: 24px; }
    .customer { border: 1px solid <?= e(theme_color('surface-border')) ?>; border-radius: 5px; padding: 12px; line-height: 1.7; }
    table { width: 100%; border-collapse: collapse; }
    th { background: <?= e(theme_color('sidebar-bg')) ?>; color: <?= e(theme_color('sidebar-text')) ?>; text-align: left; padding: 8px 6px; font-size: 10px; }
    td { border-bottom: 1px solid <?= e(theme_color('surface-border')) ?>; padding: 8px 6px; vertical-align: top; }
    .right { text-align: right; }
    .totals { width: 48%; margin: 14px 0 0 auto; }
    .totals td { border: 0; padding: 5px 6px; }
    .grand td { border-top: 1px solid <?= e(theme_color('chart-accent')) ?>; font-weight: bold; font-size: 13px; }
    .balance td { border-top: 1px solid <?= e(theme_color('surface-border')) ?>; font-weight: bold; }
    .footer { position: fixed; bottom: -18px; width: 100%; text-align: center; color: <?= e(theme_color('text-muted')) ?>; font-size: 9px; }
  </style>
</head>
<body>
  <h1>INVOICE</h1>
  <div class="meta">
    <strong>Invoice #<?= e($invoice['invoice_number']) ?></strong><br>
    Status: <span class="status"><?= e($statusLabel) ?></span><br>
    Issued: <?= e(substr((string) ($invoice['issued_at'] ?? ''), 0, 10) ?: '-') ?>
    &nbsp; | &nbsp; Due: <?= e(substr((string) ($invoice['due_date'] ?? ''), 0, 10) ?: '-') ?><br>
    <?php if (!empty($invoice['billing_period_start']) || !empty($invoice['billing_period_end'])): ?>
      Billing period: <?= e((string) ($invoice['billing_period_start'] ?? '-')) ?> to <?= e((string) ($invoice['billing_period_end'] ?? '-')) ?>
    <?php endif; ?>
  </div>

  <div class="section customer">
    <strong>Bill to</strong><br>
    <?= e($customer['name'] ?? $invoice['customer_name'] ?? 'Customer') ?><br>
    <?php if (!empty($customer['phone'])): ?><?= e($customer['phone']) ?><br><?php endif; ?>
    <?php if (!empty($customer['email'])): ?><?= e($customer['email']) ?><?php endif; ?>
  </div>

  <div class="section">
    <table>
      <thead><tr>
        <th><?= t('common.auto.description') ?></th><th class="right">Qty</th><th class="right"><?= t('common.auto.unit_price') ?></th>
        <th class="right">Tax</th><th class="right"><?= t('common.auto.line_total') ?></th>
      </tr></thead>
      <tbody>
        <?php foreach ($items as $item): ?>
          <tr>
            <td><?= e($item['description']) ?></td>
            <td class="right"><?= number_format((float) $item['quantity'], 3) ?></td>
            <td class="right"><?= e(format_money((int) $item['unit_price_minor'], $currency)) ?></td>
            <td class="right"><?= (int) $item['tax_minor'] > 0 ? e(format_money((int) $item['tax_minor'], $currency)) : '-' ?></td>
            <td class="right"><?= e(format_money((int) $item['total_minor'], $currency)) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <table class="totals">
    <tr><td>Subtotal</td><td class="right"><?= e(format_money((int) $invoice['subtotal_minor'], $currency)) ?></td></tr>
    <tr><td>Tax</td><td class="right"><?= e(format_money((int) $invoice['tax_minor'], $currency)) ?></td></tr>
    <tr class="grand"><td>Total</td><td class="right"><?= e(format_money((int) $invoice['total_minor'], $currency)) ?></td></tr>
    <tr><td>Paid</td><td class="right"><?= e(format_money((int) $invoice['paid_minor'], $currency)) ?></td></tr>
    <tr class="balance"><td><?= t('common.auto.balance_due') ?></td><td class="right"><?= e(format_money($balanceMinor, $currency)) ?></td></tr>
  </table>
  <div class="footer">Invoice <?= e($invoice['invoice_number']) ?></div>
</body>
</html>
