<div class="space-y-5">
  <a href="/hr/payroll" class="text-brand-800">← Payroll</a>
  <div class="flex flex-wrap justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-brand-800">Payroll · <?= e($run['period']) ?></h1>
      <p class="text-sm text-muted">Status: <?= e(ucwords(str_replace('_', ' ', $run['status']))) ?> · Prepared by <?= e($run['created_by_name']) ?><?= $run['approved_by_name'] ? ' · Approved by ' . e($run['approved_by_name']) : '' ?></p>
    </div>
    <div class="text-right"><p><?= t('common.auto.net_payable') ?></p><strong class="text-xl"><?= e(\App\Core\Money::ofMinor((int)$run['net_total_minor'], $run['currency_code'])->format()) ?></strong></div>
  </div>
  <div class="flex flex-wrap gap-2">
    <a class="btn-secondary" href="/hr/payroll/<?= (int)$run['id'] ?>/pdf"><?= t('common.auto.download_payroll_pdf') ?></a>
    <?php if ($run['status'] === 'draft' && $gate?->allows('payroll.manage')): ?>
      <form method="POST" action="/hr/payroll/<?= (int)$run['id'] ?>/submit"><?= csrf_field() ?><button class="btn-primary"><?= t('common.auto.submit_to_finance') ?></button></form>
    <?php endif; ?>
    <?php if ($run['status'] === 'pending_approval' && $gate?->allows('payroll.approve')): ?>
      <form method="POST" action="/hr/payroll/<?= (int)$run['id'] ?>/approve"><?= csrf_field() ?><button class="btn-primary"><?= t('common.auto.approve_payroll') ?></button></form>
    <?php endif; ?>
    <?php if ($run['status'] === 'approved' && $gate?->allows('payroll.pay')): ?>
      <form method="POST" action="/hr/payroll/<?= (int)$run['id'] ?>/paid" class="flex gap-2">
        <?= csrf_field() ?>
        <select name="payment_method" class="form-input" required><option value=""><?= t('common.auto.payment_method') ?></option><option value="mpesa">M-Pesa</option><option value="bank">Bank</option><option value="cash">Cash</option><option value="other">Other</option></select>
        <input name="payment_reference" class="form-input" placeholder="Transfer reference">
        <button class="btn-primary"><?= t('common.auto.mark_paid') ?></button>
      </form>
    <?php endif; ?>
  </div>
  <div class="card overflow-x-auto p-0">
    <table class="table-brand">
      <thead><tr><th>Employee</th><th><?= t('common.auto.department') ?></th><th>Base</th><th><?= t('common.auto.allowances') ?></th><th><?= t('common.auto.regular_deductions') ?></th><th><?= t('common.auto.unpaid_leave') ?></th><th>Net Pay</th></tr></thead>
      <tbody>
        <?php foreach ($items as $item): ?>
          <tr>
            <td><strong><?= e($item['name']) ?></strong><div class="text-xs text-muted"><?= e($item['employee_number'] ?? '') ?></div></td>
            <td><?= e($item['department'] ?? '—') ?></td>
            <td><?= e(\App\Core\Money::ofMinor((int)$item['base_salary_minor'], $run['currency_code'])->format()) ?></td>
            <td><?= e(\App\Core\Money::ofMinor((int)$item['allowance_minor'], $run['currency_code'])->format()) ?></td>
            <td><?= e(\App\Core\Money::ofMinor((int)$item['deduction_minor'], $run['currency_code'])->format()) ?></td>
            <td><?= (int)$item['unpaid_leave_days'] ?> days · <?= e(\App\Core\Money::ofMinor((int)$item['leave_deduction_minor'], $run['currency_code'])->format()) ?></td>
            <td class="font-semibold"><?= e(\App\Core\Money::ofMinor((int)$item['net_pay_minor'], $run['currency_code'])->format()) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($run['status'] === 'paid'): ?>
    <p class="card text-sm"><?= t('common.auto.paid_via') ?><?= e(wms_payment_method_label($run['payment_method'] ?? 'other')) ?><?= $run['payment_reference'] ? ' · Reference ' . e($run['payment_reference']) : '' ?> on <?= e(date('d M Y H:i', strtotime($run['paid_at']))) ?>.</p>
  <?php endif; ?>
</div>
