<?php /* Missing translations log */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/translations?locale=<?= e($locale) ?>" class="text-muted hover:text-base">← Translations</a>
    <h2 class="text-xl font-bold text-brand-800">Missing Keys - <?= e($locale) ?></h2>
  </div>
  <p class="text-sm text-muted">Keys requested at runtime that had no translation. Add them in the string editor.</p>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('check') ?> <?= t('common.auto.no_missing_keys_logged_for') ?> <?= e($locale) ?>.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Domain</th><th>Key</th><th><?= t('common.auto.logged_at') ?></th><th><span class="sr-only">Edit</span></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="font-mono text-xs text-brand-800"><?= e($r['domain']) ?></td>
              <td class="font-mono text-xs"><?= e($r['key']) ?></td>
              <td class="text-xs text-muted"><?= e(substr($r['logged_at'],0,16)) ?></td>
              <td class="text-end">
                <a href="/translations/strings?locale=<?= e($locale) ?>&domain=<?= e($r['domain']) ?>&search=<?= urlencode($r['key']) ?>"
                   class="text-xs text-link hover:underline">Edit →</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
