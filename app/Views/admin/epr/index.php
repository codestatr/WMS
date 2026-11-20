<?php /* EPR Dashboard */ ?>
<div class="space-y-5">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800">EPR - Extended Producer Responsibility</h2>
    <div class="flex gap-2">
      <a href="/epr/producers" class="btn-secondary text-sm"><?= t('common.auto.producers') ?></a>
      <a href="/epr/reports" class="btn-secondary text-sm">Reports</a>
      <?php if ($gate?->allows('epr.manage')): ?>
        <a href="/epr/reports/create" class="btn-primary text-sm">+ New Report</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Year selector -->
  <form method="GET" class="flex items-center gap-2">
    <label class="form-label mb-0 text-sm">Year</label>
    <select name="year" class="form-input text-sm" onchange="this.form.submit()">
      <?php foreach (range(date('Y'), date('Y')-4) as $y): ?>
        <option value="<?= $y ?>" <?= $year===$y?'selected':'' ?>><?= $y ?></option>
      <?php endforeach; ?>
    </select>
  </form>

  <!-- Compliance summary -->
  <?php if (!empty($summary)): ?>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
      <?php foreach ([
        ['Compliant',      (int)($summary['compliant']??0),     'text-green-700'],
        ['Non-Compliant',  (int)($summary['non_compliant']??0), 'text-red-600'],
        ['Pending Review', (int)($summary['pending_review']??0),'text-yellow-600'],
        ['Draft',          (int)($summary['draft']??0),         'text-muted'],
      ] as [$lbl,$val,$cls]): ?>
        <div class="card text-center"><p class="text-2xl font-bold <?= $cls ?>"><?= $val ?></p><p class="text-xs text-muted"><?= $lbl ?></p></div>
      <?php endforeach; ?>
    </div>
    <div class="grid grid-cols-3 gap-3">
      <?php foreach ([
        ['Obligation',  number_format((float)($summary['total_obligation']??0),1).' t'],
        ['Collected',   number_format((float)($summary['total_collected']??0),1).' t'],
        ['Recycled',    number_format((float)($summary['total_recycled']??0),1).' t'],
      ] as [$lbl,$val]): ?>
        <div class="card text-center"><p class="text-xl font-bold text-brand-800"><?= $val ?></p><p class="text-xs text-muted"><?= $lbl ?></p></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <!-- Recent reports -->
    <div class="card space-y-2">
      <div class="flex items-center justify-between"><h3 class="font-semibold text-sm"><?= t('common.auto.recent_reports') ?></h3><a href="/epr/reports?year=<?= $year ?>" class="text-xs text-link hover:underline">All →</a></div>
      <?php if (empty($recent)): ?><p class="text-sm text-muted"><?= t('common.auto.no_reports_for') ?><?= $year ?>.</p><?php else: ?>
        <?php $statusColors=['draft'=>'badge-neutral','submitted'=>'badge-warning','accepted'=>'badge-success','rejected'=>'badge-danger']; ?>
        <ul class="divide-y divide-surface">
          <?php foreach ($recent as $r): ?>
            <li class="py-2 flex justify-between items-center">
              <div><a href="/epr/reports/<?= (int)$r['id'] ?>" class="text-sm font-medium text-link hover:underline"><?= e($r['producer_name']??'-') ?></a>
                <p class="text-xs text-muted"><?= $r['reporting_period'] ?> <?= $r['reporting_year'] ?></p></div>
              <span class="badge <?= $statusColors[$r['status']]??'badge-neutral' ?> text-xs"><?= e(ucfirst(str_replace('_',' ',$r['status']))) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <!-- Registered producers -->
    <div class="card space-y-2">
      <div class="flex items-center justify-between"><h3 class="font-semibold text-sm"><?= t('common.auto.registered_producers') ?></h3><a href="/epr/producers" class="text-xs text-link hover:underline">All →</a></div>
      <?php if (empty($producers)): ?><p class="text-sm text-muted">No producers registered.</p><?php else: ?>
        <ul class="divide-y divide-surface">
          <?php foreach ($producers as $p): ?>
            <li class="py-2"><a href="/epr/producers/<?= (int)$p['id'] ?>" class="text-sm font-medium text-link hover:underline"><?= e($p['name']) ?></a>
              <p class="text-xs text-muted"><?= e($p['registration_number']??'-') ?> · <?= (int)$p['report_count'] ?> reports</p></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</div>
