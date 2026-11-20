<?php /* Translation Manager - domain overview */ ?>
<div class="space-y-5">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.translation_manager') ?></h2>
    <div class="flex gap-2 items-center">
      <form method="GET" class="flex gap-2 items-center">
        <label class="form-label mb-0 text-sm">Locale</label>
        <select name="locale" class="form-input text-sm" onchange="this.form.submit()">
          <?php foreach ($locales as $l): ?>
            <option value="<?= e($l['code']) ?>" <?= $locale===$l['code']?'selected':'' ?>>
              <?= e($l['name_en']) ?> (<?= e($l['code']) ?>)
              <?php if ((int)$l['tier'] >= 3): ?> <?= ui_icon('building') ?><?php endif; ?>
            </option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>
  </div>

  <!-- Missing key alert -->
  <?php if ($missingCount > 0): ?>
    <div class="rounded-md border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800 flex items-center justify-between">
      <span><?= $missingCount ?> missing translation key(s) logged for <strong><?= e($locale) ?></strong></span>
      <a href="/translations/missing?locale=<?= e($locale) ?>" class="text-link underline text-xs">View log →</a>
    </div>
  <?php endif; ?>

  <!-- Domain stats grid -->
  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
    <?php foreach ($summary as $row): ?>
      <?php
      $pct  = (int)$row['completion_pct'];
      $color = $pct >= 90 ? 'bg-green-500' : ($pct >= 60 ? 'bg-yellow-400' : 'bg-red-400');
      ?>
      <a href="/translations/strings?locale=<?= e($locale) ?>&domain=<?= e($row['domain']) ?>"
         class="card hover:border-brand-300 transition-colors">
        <div class="flex items-center justify-between mb-2">
          <span class="font-semibold text-sm"><?= e($row['domain']) ?></span>
          <span class="text-sm font-bold <?= $pct>=90?'text-green-700':($pct>=60?'text-yellow-600':'text-red-600') ?>"><?= $pct ?>%</span>
        </div>
        <div class="w-full bg-gray-100 rounded-sm h-2 mb-2">
          <div class="<?= $color ?> h-2 rounded-sm" style="width:<?= $pct ?>%"></div>
        </div>
        <div class="flex gap-3 text-xs text-muted">
          <span class="text-green-700"><?= ui_icon('check') ?> <?= (int)$row['approved'] ?></span>
          <span class="text-yellow-600">~ <?= (int)$row['machine_draft'] ?></span>
          <span class="text-orange-600">? <?= (int)$row['needs_review'] ?></span>
          <span class="text-red-600"><?= ui_icon('close') ?> <?= (int)$row['missing'] ?></span>
        </div>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Quick actions -->
  <div class="card flex flex-wrap gap-3 items-end">
    <h3 class="font-semibold text-sm w-full"><?= t('common.auto.quick_actions') ?></h3>
    <form method="POST" action="/translations/import" class="flex gap-2 items-end flex-wrap">
      <?= csrf_field() ?>
      <div>
        <label class="form-label text-xs">Import lang/ file</label>
        <select name="locale" class="form-input text-sm">
          <?php foreach ($locales as $l): ?>
            <option value="<?= e($l['code']) ?>"><?= e($l['name_en']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="form-label text-xs">Domain</label>
        <select name="domain" class="form-input text-sm">
          <?php foreach ($domains as $d): ?><option value="<?= e($d) ?>"><?= e($d) ?></option><?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn-secondary text-sm">Import</button>
    </form>
    <a href="/translations/glossary?locale=<?= e($locale) ?>" class="btn-secondary text-sm"><?= ui_icon('file') ?> Glossary</a>
    <a href="/translations/missing?locale=<?= e($locale) ?>" class="btn-secondary text-sm"><?= t('common.auto.missing_log') ?></a>
  </div>
</div>
