<?php $statusColors=['pending'=>'badge-warning','active'=>'badge-success','suspended'=>'badge-danger','deregistered'=>'badge-neutral'];
$reportColors=['draft'=>'badge-neutral','submitted'=>'badge-warning','accepted'=>'badge-success','rejected'=>'badge-danger']; ?>
<div class="space-y-5">
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div><div class="flex items-center gap-3"><a href="/epr/producers" class="text-muted hover:text-base">← Producers</a></div>
      <h2 class="text-xl font-bold text-brand-800 mt-1"><?= e($producer['name']) ?></h2>
      <p class="text-xs text-muted font-mono"><?= e($producer['registration_number']??'') ?></p></div>
    <div class="flex gap-2">
      <?php if ($gate?->allows('epr.manage')): ?>
        <a href="/epr/producers/<?= (int)$producer['id'] ?>/edit" class="btn-secondary text-sm">Edit</a>
        <a href="/epr/reports/create?producer_id=<?= (int)$producer['id'] ?>" class="btn-primary text-sm">+ New Report</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <div class="card space-y-2">
      <h3 class="font-semibold text-sm">Contact</h3>
      <dl class="text-sm space-y-1">
        <div class="flex gap-2"><dt class="text-muted w-24">Email</dt><dd><?= e($producer['contact_email']??'-') ?></dd></div>
        <div class="flex gap-2"><dt class="text-muted w-24">Phone</dt><dd><?= e($producer['contact_phone']??'-') ?></dd></div>
        <div class="flex gap-2"><dt class="text-muted w-24">Tax ID</dt><dd><?= e($producer['tax_id']??'-') ?></dd></div>
        <div class="flex gap-2"><dt class="text-muted w-24">Status</dt><dd><span class="badge <?= $statusColors[$producer['status']]??'badge-neutral' ?> text-xs"><?= e(ucfirst($producer['status'])) ?></span></dd></div>
      </dl>
    </div>
    <!-- Certificates -->
    <div class="card space-y-2">
      <h3 class="font-semibold text-sm"><?= t('common.auto.epr_certificates') ?></h3>
      <?php if (empty($certs)): ?><p class="text-sm text-muted">No certificates issued.</p><?php else: ?>
        <ul class="divide-y divide-surface">
          <?php foreach ($certs as $c): ?>
            <li class="py-2 text-sm">
              <p class="font-mono font-medium"><?= e($c['verify_code']) ?></p>
              <p class="text-xs text-muted"><?= (int)$c['reporting_year'] ?> · Issued <?= e(date('d M Y', strtotime($c['issued_at']))) ?></p>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <!-- Reports -->
  <div class="card p-0 overflow-x-auto">
    <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('common.auto.epr_reports') ?></div>
    <?php if (empty($reports)): ?><div class="p-6 text-center text-muted">No reports yet.</div><?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Year</th><th>Period</th><th class="text-end">Obligation (t)</th><th class="text-end">Collected (t)</th><th>Status</th><th><span class="sr-only">View</span></th></tr></thead>
        <tbody>
          <?php foreach ($reports as $r): ?>
            <tr>
              <td><?= (int)$r['reporting_year'] ?></td>
              <td class="text-sm"><?= e(ucfirst($r['reporting_period'])) ?></td>
              <td class="text-end text-sm"><?= number_format((float)$r['obligation_tonnes'],1) ?></td>
              <td class="text-end text-sm"><?= number_format((float)$r['collected_tonnes'],1) ?></td>
              <td><span class="badge <?= $reportColors[$r['status']]??'badge-neutral' ?> text-xs"><?= e(ucfirst(str_replace('_',' ',$r['status']))) ?></span></td>
              <td class="text-end"><a href="/epr/reports/<?= (int)$r['id'] ?>" class="text-sm text-link hover:underline">View</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
