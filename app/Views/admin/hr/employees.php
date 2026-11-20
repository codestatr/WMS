<div class="space-y-5">
  <div class="flex flex-wrap items-start justify-between gap-4"><div><h1 class="text-xl font-bold text-brand-800">HR · Employee Records</h1><p class="text-sm text-muted mt-1">Manage employment details and the monthly amounts used to prepare payroll.</p></div>
    <div class="flex flex-wrap gap-2"><?php if ($gate?->allows('hr.employees.view')): ?><a class="btn-secondary" href="/hr/employees/pdf"><?= t('common.auto.download_pdf') ?></a><?php endif; ?><?php if ($gate?->allows('hr.employees.manage')): ?><a class="btn-secondary" href="/hr/employees/import-template"><?= t('common.auto.download_csv_template') ?></a><?php endif; ?></div>
  </div>
  <?php if ($gate?->allows('hr.employees.manage')): ?>
  <section class="card space-y-3">
    <div><h2 class="font-semibold"><?= t('common.auto.import_employee_records') ?></h2><p class="text-sm text-muted">Upload a CSV (up to 10 MB) to update HR records for existing staff accounts. Rows are processed in small batches to keep the page responsive.</p></div>
    <form id="employee-csv-import" method="POST" action="/hr/employees/import" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
      <?= csrf_field() ?>
      <label class="text-sm">CSV file<input type="file" name="employee_csv" accept=".csv,text/csv" class="form-input mt-1" required></label>
      <button id="employee-csv-import-submit" class="btn-primary" type="submit"><?= t('common.auto.import_csv') ?></button>
    </form>
    <div id="employee-csv-import-progress" class="hidden text-sm" role="status" aria-live="polite"></div>
  </section>
  <?php endif; ?>
  <div><h1 class="text-xl font-bold text-brand-800">HR · Employee Records</h1><p class="text-sm text-muted mt-1">Manage employment details and the monthly amounts used to prepare payroll.</p></div>
  <div class="card overflow-x-auto p-0">
    <table class="table-brand min-w-[1100px]"><thead><tr><th>Employee</th><th>Role / Department</th><th>Employee No.</th><th><?= t('common.auto.job_title') ?></th><th><?= t('common.auto.hire_date') ?></th><th><?= t('common.auto.monthly_salary') ?></th><th><?= t('common.auto.allowance') ?></th><th><?= t('common.auto.deduction') ?></th><th><?= t('common.auto.emergency_contact') ?></th><th></th></tr></thead><tbody>
    <?php foreach($employees as $employee): ?>
      <tr><td><strong><?= e($employee['name']) ?></strong><div class="text-xs text-muted"><?= e($employee['email'] ?: $employee['phone'] ?: '') ?></div><span class="badge <?= $employee['status']==='active'?'badge-success':'badge-neutral' ?> text-xs"><?= e(ucfirst($employee['status'])) ?></span></td>
      <td><?= e($employee['role_name']) ?><div class="text-xs text-muted"><?= e($employee['department'] ?? '') ?></div></td>
      <td colspan="8"><form method="POST" action="/hr/employees/<?= (int)$employee['id'] ?>" class="grid grid-cols-2 lg:grid-cols-8 gap-2 items-end">
        <?= csrf_field() ?>
        <div><label class="text-xs">Employee No.</label><input name="employee_number" class="form-input" value="<?= e($employee['employee_number'] ?? '') ?>"></div>
        <div><label class="text-xs"><?= t('common.auto.department') ?></label><input name="department" class="form-input" value="<?= e($employee['department'] ?? '') ?>"></div>
        <div><label class="text-xs"><?= t('common.auto.job_title') ?></label><input name="job_title" class="form-input" value="<?= e($employee['job_title'] ?? '') ?>"></div>
        <div><label class="text-xs"><?= t('common.auto.hire_date') ?></label><input name="hire_date" type="date" class="form-input" value="<?= e($employee['hire_date'] ?? '') ?>"></div>
        <div><label class="text-xs">Salary / month</label><input name="monthly_salary" type="number" min="0" step="0.01" class="form-input" value="<?= e((string)\App\Core\Money::ofMinor((int)$employee['monthly_salary_minor'],$tenant->currencyCode())->decimal()) ?>"></div>
        <div><label class="text-xs"><?= t('common.auto.allowance') ?></label><input name="monthly_allowance" type="number" min="0" step="0.01" class="form-input" value="<?= e((string)\App\Core\Money::ofMinor((int)$employee['monthly_allowance_minor'],$tenant->currencyCode())->decimal()) ?>"></div>
        <div><label class="text-xs"><?= t('common.auto.deduction') ?></label><input name="monthly_deduction" type="number" min="0" step="0.01" class="form-input" value="<?= e((string)\App\Core\Money::ofMinor((int)$employee['monthly_deduction_minor'],$tenant->currencyCode())->decimal()) ?>"></div>
        <div><label class="text-xs"><?= t('common.auto.emergency_name') ?></label><input name="emergency_contact_name" class="form-input" value="<?= e($employee['emergency_contact_name'] ?? '') ?>"></div>
        <div><label class="text-xs"><?= t('common.auto.emergency_phone') ?></label><input name="emergency_contact_phone" class="form-input" value="<?= e($employee['emergency_contact_phone'] ?? '') ?>"></div>
        <div class="col-span-2 lg:col-span-8 flex justify-end"><button class="btn-primary" type="submit"><?= t('common.auto.save_hr_record') ?></button></div>
      </form></td></tr>
    <?php endforeach; ?>
    <?php if(!$employees): ?><tr><td colspan="10" class="text-center text-muted p-6">No staff accounts found.</td></tr><?php endif; ?>
    </tbody></table>
  </div>
</div>
