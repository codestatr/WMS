<div class="space-y-5">
  <div>
    <h1 class="text-xl font-bold text-brand-800"><?= t('common.auto.my_payslips') ?></h1>
    <p class="text-sm text-muted">Only payroll runs marked paid are shown here.</p>
  </div>
  <div class="card overflow-x-auto p-0">
    <table class="table-brand">
      <thead><tr><th><?= t('common.auto.pay_period') ?></th><th><?= t('common.auto.base_salary') ?></th><th><?= t('common.auto.allowance') ?></th><th><?= t('common.auto.regular_deductions') ?></th><th><?= t('common.auto.unpaid_leave') ?></th><th>Net Paid</th><th>Paid On</th><th>PDF</th></tr></thead>
      <tbody>
        <?php foreach ($items as $item): ?>
          <tr>
            <td><?= e($item['period']) ?></td>
            <td><?= e(\App\Core\Money::ofMinor((int)$item['base_salary_minor'], $item['currency_code'])->format()) ?></td>
            <td><?= e(\App\Core\Money::ofMinor((int)$item['allowance_minor'], $item['currency_code'])->format()) ?></td>
            <td><?= e(\App\Core\Money::ofMinor((int)$item['deduction_minor'], $item['currency_code'])->format()) ?></td>
            <td><?= (int)$item['unpaid_leave_days'] ?> days · <?= e(\App\Core\Money::ofMinor((int)$item['leave_deduction_minor'], $item['currency_code'])->format()) ?></td>
            <td class="font-semibold"><?= e(\App\Core\Money::ofMinor((int)$item['net_pay_minor'], $item['currency_code'])->format()) ?></td>
            <td><?= e($item['paid_at'] ? date('d M Y', strtotime($item['paid_at'])) : '—') ?></td>
            <td><a class="btn-secondary text-sm" href="/my/payroll/<?= (int)$item['payroll_run_id'] ?>/pdf">Download</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$items): ?><tr><td colspan="8" class="text-center text-muted p-6">No paid payslips are available.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
