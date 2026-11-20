<?php /* Translation Glossary */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/translations?locale=<?= e($locale) ?>" class="text-muted hover:text-base">← Translations</a>
    <h2 class="text-xl font-bold text-brand-800">Glossary - <?= e($locale) ?></h2>
  </div>
  <p class="text-sm text-muted">Standard terms and their approved translations. Translators should follow these consistently.</p>

  <?php if ($gate?->allows('translations.edit')): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm">Add Term</h3>
      <form method="POST" action="/translations/glossary/store" class="grid grid-cols-2 gap-3 items-end">
        <?= csrf_field() ?>
        <input type="hidden" name="locale" value="<?= e($locale) ?>">
        <div><label class="form-label text-xs">English Term *</label><input type="text" name="term" class="form-input" required maxlength="150"></div>
        <div><label class="form-label text-xs"><?= t('common.auto.translation_in') ?><?= e($locale) ?> *</label><input type="text" name="definition" class="form-input" required maxlength="500"></div>
        <div class="col-span-2 flex justify-end"><button type="submit" class="btn-primary text-sm">Add</button></div>
      </form>
    </div>
  <?php endif; ?>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($terms)): ?>
      <div class="p-8 text-center text-muted"><?= t('common.auto.no_glossary_terms_for') ?><?= e($locale) ?> yet.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th><?= t('common.auto.english_term') ?></th><th>Translation (<?= e($locale) ?>)</th><th>Added</th></tr></thead>
        <tbody>
          <?php foreach ($terms as $t): ?>
            <tr>
              <td class="font-medium text-sm"><?= e($t['term']) ?></td>
              <td class="text-sm"><?= e($t['definition']) ?></td>
              <td class="text-xs text-muted"><?= e(substr($t['created_at'],0,10)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
