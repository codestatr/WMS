<div class="space-y-5">
  <a href="/hr/payroll" class="text-brand-800">← Payroll</a>
  <div class="flex flex-wrap justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-brand-800">Payroll · <?= e($run['period']) ?></h1>
      <p class="text-sm text-muted">Status: <?= e(ucwords(str_replace('_', ' ', $run['status']))) ?> · Prepared by <?= e($run['created_by_name']) ?><?= $run['approved_by_name'] ? ' · Approved by ' . e($run['approved_by_name']) : '' ?></p>
    </div>
    <div class="text-right"><p>Net payable</p><strong class="text-xl"><?= e(\App\Core\Money::ofMinor((int)$run['net_total_minor'], $run['currency_code'])->format()) ?></strong></div>
  </div>
  <div class="flex flex-wrap gap-2">
    <a class="btn-secondary" href="/hr/payroll/<?= (int)$run['id'] ?>/pdf">Download payroll PDF</a>
    <?php if ($run['status'] === 'draft' && $gate?->allows('payroll.manage')): ?>
      <form method="POST" action="/hr/payroll/<?= (int)$run['id'] ?>/submit"><?= csrf_field() ?><button class="btn-primary">Submit to Finance</button></form>
    <?php endif; ?>
    <?php if ($run['status'] === 'pending_approval' && $gate?->allows('payroll.approve')): ?>
      <form method="POST" action="/hr/payroll/<?= (int)$run['id'] ?>/approve"><?= csrf_field() ?><button class="btn-primary">Approve Payroll</button></form>
    <?php endif; ?>
    <?php if ($run['status'] === 'approved' && $gate?->allows('payroll.pay')): ?>
      <form method="POST" action="/hr/payroll/<?= (int)$run['id'] ?>/paid" class="flex gap-2">
        <?= csrf_field() ?>
        <select name="payment_method" class="form-input" required><option value="">Payment method</option><option value="mpesa">M-Pesa</option><option value="bank">Bank</option><option value="cash">Cash</option><option value="other">Other</option></select>
        <input name="payment_reference" class="form-input" placeholder="Transfer reference">
        <button class="btn-primary">Mark Paid</button>
      </form>
    <?php endif; ?>
  </div>
  <div class="card overflow-x-auto p-0">
    <table class="table-brand">
      <thead><tr><th>Employee</th><th>Department</th><th>Base</th><th>Allowances</th><th>Regular Deductions</th><th>Unpaid Leave</th><th>Net Pay</th></tr></thead>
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
    <p class="card text-sm">Paid via <?= e(strtoupper($run['payment_method'] ?? 'other')) ?><?= $run['payment_reference'] ? ' · Reference ' . e($run['payment_reference']) : '' ?> on <?= e(date('d M Y H:i', strtotime($run['paid_at']))) ?>.</p>
  <?php endif; ?>
</div>
