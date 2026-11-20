<?php $sc=['draft'=>'badge-neutral','submitted'=>'badge-warning','accepted'=>'badge-success','rejected'=>'badge-danger']; ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3"><a href="/epr" class="text-muted hover:text-base">← EPR</a><h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.epr_reports') ?></h2></div>
    <?php if ($gate?->allows('epr.manage')): ?><a href="/epr/reports/create" class="btn-primary">+ New Report</a><?php endif; ?>
  </div>
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div><label class="form-label">Producer</label>
      <select name="producer_id" class="form-input">
        <option value="">All</option>
        <?php foreach ($producers as $p): ?><option value="<?= (int)$p['id'] ?>" <?= ($filters['producer_id']??'')===(string)$p['id']?'selected':'' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="form-label">Year</label>
      <select name="year" class="form-input">
        <option value=""><?= t('common.auto.all_years') ?></option>
        <?php foreach ($years as $y): ?><option value="<?= $y ?>" <?= ($filters['year']??'')===(string)$y?'selected':'' ?>><?= $y ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="form-label">Status</label>
      <select name="status" class="form-input">
        <option value="">All</option>
        <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst(str_replace('_',' ',$s))) ?></option><?php endforeach; ?>
      </select></div>
    <button type="submit" class="btn-primary">Filter</button>
  </form>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?><div class="p-8 text-center text-muted">No reports found.</div><?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Producer</th><th>Year</th><th>Period</th><th class="text-end">Obligation (t)</th><th class="text-end">Collected (t)</th><th>Status</th><th><span class="sr-only">View</span></th></tr></thead>
        <tbody>
          <?php foreach ($result['data'] as $r): ?>
            <tr>
              <td><a href="/epr/producers/<?= (int)$r['producer_id'] ?>" class="text-sm font-medium text-link hover:underline"><?= e($r['producer_name']??'-') ?></a></td>
              <td><?= (int)$r['reporting_year'] ?></td>
              <td class="text-sm text-muted"><?= e(ucfirst($r['reporting_period'])) ?></td>
              <td class="text-end text-sm"><?= number_format((float)$r['obligation_tonnes'],1) ?></td>
              <td class="text-end text-sm"><?= number_format((float)$r['collected_tonnes'],1) ?></td>
              <td><span class="badge <?= $sc[$r['status']]??'badge-neutral' ?> text-xs"><?= e(ucfirst(str_replace('_',' ',$r['status']))) ?></span></td>
              <td class="text-end"><a href="/epr/reports/<?= (int)$r['id'] ?>" class="text-sm text-link hover:underline">View</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
