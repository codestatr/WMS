<?php /* Low-data customer portal dashboard */ ?>
<h1><?= e($customer['name'] ?? 'My Account') ?></h1>

<div class="nav">
  <a href="/portal" class="active">Home</a>
  <a href="/portal/invoices">Invoices</a>
  <a href="/portal/pickups">Pickup</a>
  <a href="/portal/tickets">Support</a>
  <a href="/portal/profile">Profile</a>
</div>

<?php if ($outstanding > 0): ?>
  <div class="card" style="border-color:red">
    <strong>Outstanding balance: <?= format_money($outstanding, $currency) ?></strong>
    <a href="/portal/invoices">Pay now</a>
  </div>
<?php endif; ?>

<div class="card">
  <strong>Next collection:</strong>
  <?= $nextCollection ? e(date('d M Y', strtotime($nextCollection['scheduled_date']))) . ' - ' . e($nextCollection['route_name']) : 'Not scheduled' ?>
</div>

<?php if (!empty($recentInvoices)): ?>
  <h2><?= t('common.auto.recent_invoices') ?></h2>
  <table>
    <thead><tr><th>Invoice</th><th>Amount</th><th>Status</th></tr></thead>
    <tbody>
      <?php foreach ($recentInvoices as $inv): ?>
        <tr>
          <td><a href="/portal/invoices/<?= (int)$inv['id'] ?>"><?= e($inv['invoice_number']) ?></a></td>
          <td><?= format_money((int)$inv['total_minor'], $inv['currency_code']) ?></td>
          <td><span class="badge <?= $inv['status']==='paid'?'ok':($inv['status']==='overdue'?'err':'warn') ?>"><?= e(ucfirst($inv['status'])) ?></span></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>

<p class="muted" style="margin-top:8px">Reward points: <strong><?= number_format($points) ?></strong></p>
