<?php $sc=['draft'=>'badge-neutral','submitted'=>'badge-warning','accepted'=>'badge-success','rejected'=>'badge-danger']; ?>
<div class="space-y-5">
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div>
      <div class="flex items-center gap-3"><a href="/epr/reports" class="text-muted hover:text-base">← Reports</a></div>
      <h2 class="text-xl font-bold text-brand-800 mt-1"><?= e($report['producer_name']??'-') ?></h2>
      <p class="text-sm text-muted"><?= ucfirst($report['reporting_period']) ?> <?= (int)$report['reporting_year'] ?></p>
    </div>
    <div class="flex gap-2 flex-wrap">
      <span class="badge <?= $sc[$report['status']]??'badge-neutral' ?> self-center"><?= e(ucfirst(str_replace('_',' ',$report['status']))) ?></span>
      <?php if ($report['status']==='draft' && $gate?->allows('epr.manage')): ?>
        <form method="POST" action="/epr/reports/<?= (int)$report['id'] ?>/submit"><?= csrf_field() ?><button class="btn-primary text-sm"><?= t('common.auto.submit_for_verification') ?></button></form>
      <?php endif; ?>
      <?php if ($report['status']==='submitted' && $gate?->allows('epr.verify')): ?>
        <form method="POST" action="/epr/reports/<?= (int)$report['id'] ?>/verify" class="flex gap-2">
          <?= csrf_field() ?>
          <input type="text" name="notes" class="form-input text-sm" placeholder="Verification notes">
          <select name="verdict" class="form-input text-sm"><option value="compliant"><?= t('common.auto.compliant') ?></option><option value="non_compliant">Non-Compliant</option></select>
          <button class="btn-primary text-sm">Verify</button>
        </form>
      <?php endif; ?>
      <?php if ($report['status']==='accepted' && $gate?->allows('epr.verify')): ?>
        <form method="POST" action="/epr/reports/<?= (int)$report['id'] ?>/certificate"><?= csrf_field() ?><button class="btn-primary text-sm bg-green-700 hover:bg-green-800"><?= ui_icon('file') ?> <?= t('common.auto.issue_certificate') ?></button></form>
      <?php endif; ?>
    </div>
  </div>

  <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
    <?php foreach ([
      ['Obligation',  number_format((float)$report['obligation_tonnes'],3).' t'],
      ['Collected',   number_format((float)$report['collected_tonnes'],3).' t'],
      ['Recycled',    number_format((float)$report['recycled_tonnes'],3).' t'],
      ['Recovered',   number_format((float)$report['recovered_tonnes'],3).' t'],
    ] as [$lbl,$val]): ?>
      <div class="card text-center"><p class="text-lg font-bold text-brand-800"><?= $val ?></p><p class="text-xs text-muted"><?= $lbl ?></p></div>
    <?php endforeach; ?>
  </div>

  <?php if ($report['notes']): ?>
    <div class="card"><p class="text-xs text-muted mb-1">Notes</p><p class="text-sm"><?= e($report['notes']) ?></p></div>
  <?php endif; ?>
  <?php if ($report['verification_notes']): ?>
    <div class="card border-brand-200 bg-brand-50"><p class="text-xs text-muted mb-1"><?= t('common.auto.verification_notes') ?></p><p class="text-sm"><?= e($report['verification_notes']) ?></p></div>
  <?php endif; ?>

  <?php if (!empty($certs)): ?>
    <div class="card"><h3 class="font-semibold text-sm mb-3"><?= t('common.auto.issued_certificates') ?></h3>
      <?php foreach ($certs as $c): ?>
        <div class="flex justify-between items-center py-2 border-b border-surface last:border-0">
          <span class="font-mono text-sm"><?= e($c['certificate_number']) ?></span>
          <span class="text-xs text-muted"><?= e(substr($c['issued_at'],0,10)) ?> · Valid to <?= e(substr($c['valid_to'],0,10)) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
