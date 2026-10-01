<?php /* Customer CSV import form */ ?>
<div class="max-w-xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/customers" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= te('action.import') ?> <?= te('nav.customers') ?></h2>
  </div>

  <?php foreach (\App\Core\Session::getFlash() as $type => $msgs): ?>
    <?php foreach ($msgs as $m): ?>
      <div class="panel-tint text-sm" role="alert"><?= e($m) ?></div>
    <?php endforeach; ?>
  <?php endforeach; ?>

  <div class="panel-tint text-sm space-y-1">
    <p class="font-semibold"><?= te('common.csv_format') ?: 'CSV format' ?>:</p>
    <code class="block bg-surface border border-surface rounded px-3 py-2 text-xs font-mono">
      name, email, phone, type (household/business/institution)
    </code>
    <p class="text-muted"><?= te('common.csv_import_note') ?: 'First row may be a header (detected automatically). Duplicate phones are skipped.' ?> CSV files may be up to 10 MB.</p>
  </div>

  <form method="POST" action="/customers/import" enctype="multipart/form-data" class="card space-y-4">
    <?= csrf_field() ?>
    <div>
      <label for="csv_file" class="form-label"><?= te('common.csv_file') ?: 'CSV File' ?> *</label>
      <input type="file" id="csv_file" name="csv_file" accept=".csv,text/csv"
             class="form-input" required>
    </div>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary"><?= te('action.import') ?></button>
      <a href="/customers" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
