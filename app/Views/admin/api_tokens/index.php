<?php /* API Tokens management */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('api_tokens.heading') ?></h2>
  </div>

  <!-- New token alert (shown once) -->
  <?php if ($newToken): ?>
    <div role="alert" class="rounded-md border border-green-200 bg-green-50 p-4 space-y-2">
      <p class="font-semibold text-green-800"><?= ui_icon('check') ?> <?= te('api_tokens.created_notice') ?></p>
      <div class="flex gap-2 items-center">
        <code id="new-token-code" class="flex-1 font-mono text-sm bg-white border border-green-300 rounded px-3 py-2 select-all break-all">
          <?= e($newToken) ?>
        </code>
        <button type="button" onclick="copyToken()" class="btn-secondary text-sm flex-shrink-0"><?= te('api_tokens.copy') ?></button>
      </div>
    </div>
    <script>function copyToken(){navigator.clipboard.writeText(document.getElementById('new-token-code').textContent.trim())}</script>
  <?php endif; ?>

  <!-- Create form -->
  <?php if ($gate?->allows('api_tokens.manage')): ?>
    <div class="card space-y-4">
      <h3 class="font-semibold text-sm"><?= te('api_tokens.create_heading') ?></h3>
      <form method="POST" action="/api-tokens" class="space-y-3" novalidate>
        <?= csrf_field() ?>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
          <div class="col-span-2">
            <label class="form-label text-xs"><?= te('api_tokens.name') ?> *</label>
            <input type="text" name="name" class="form-input" required maxlength="100"
                   placeholder="e.g. Mobile App, Zapier Integration">
          </div>
          <div>
            <label class="form-label text-xs"><?= te('api_tokens.expires') ?></label>
            <input type="number" name="expires_days" min="1" max="3650" class="form-input" placeholder="<?= te('api_tokens.never') ?>">
          </div>
        </div>
        <div>
          <label class="form-label text-xs mb-2"><?= te('api_tokens.scopes') ?> *</label>
          <div class="grid grid-cols-2 md:grid-cols-3 gap-2">
            <?php foreach ($scopes as $slug => $desc): ?>
              <label class="flex items-start gap-2 text-sm cursor-pointer p-2 rounded border border-surface hover:bg-surface-tint">
                <input type="checkbox" name="scopes[]" value="<?= e($slug) ?>"
                       class="mt-0.5 flex-shrink-0"
                       <?= $slug === 'admin:full' ? 'id="scope-admin-full"' : '' ?>>
                <div>
                  <p class="font-mono text-xs text-brand-800"><?= e($slug) ?></p>
                  <p class="text-xs text-muted"><?= e($desc) ?></p>
                </div>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="flex justify-end">
          <button type="submit" class="btn-primary"><?= te('api_tokens.generate') ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <!-- Token list -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($tokens)): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('lock', 'ui-icon text-4xl') ?>
        <p class="mt-2"> <?= te('api_tokens.empty') ?></p>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr><th><?= te('api_tokens.name') ?></th><th><?= te('api_tokens.scopes') ?></th><th><?= te('api_tokens.last_used') ?></th><th><?= te('api_tokens.expires_heading') ?></th><th><?= te('api_tokens.status') ?></th><th><span class="sr-only">Revoke</span></th></tr>
        </thead>
        <tbody>
          <?php foreach ($tokens as $tok): ?>
            <tr class="<?= $tok['is_revoked'] || $tok['is_expired'] ? 'opacity-60' : '' ?>">
              <td class="font-medium text-sm"><?= e($tok['name']) ?></td>
              <td>
                <div class="flex flex-wrap gap-1">
                  <?php foreach (array_slice($tok['scopes_arr'], 0, 4) as $s): ?>
                    <span class="badge badge-info text-xs font-mono"><?= e($s) ?></span>
                  <?php endforeach; ?>
                  <?php if (count($tok['scopes_arr']) > 4): ?>
                    <span class="text-xs text-muted">+<?= count($tok['scopes_arr'])-4 ?> more</span>
                  <?php endif; ?>
                </div>
              </td>
              <td class="text-xs text-muted"><?= e(substr($tok['last_used_at'] ?? 'Never', 0, 16)) ?></td>
              <td class="text-xs text-muted"><?= $tok['expires_at'] ? e(substr($tok['expires_at'],0,10)) : '∞' ?></td>
              <td>
                <?php if ($tok['is_revoked']): ?>
                  <span class="badge badge-danger text-xs"> <?= te('api_tokens.revoked') ?></span>
                <?php elseif ($tok['is_expired']): ?>
                  <span class="badge badge-warning text-xs"> <?= te('api_tokens.expired') ?></span>
                <?php else: ?>
                  <span class="badge badge-success text-xs"> <?= te('api_tokens.active') ?></span>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <?php if (!$tok['is_revoked'] && $gate?->allows('api_tokens.manage')): ?>
                  <form method="POST" action="/api-tokens/<?= (int)$tok['id'] ?>/revoke" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-red-600 hover:underline"
                            data-confirm="<?= e(te('api_tokens.confirm_revoke')) ?>"><?= te('api_tokens.revoke') ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <!-- Scope reference -->
  <details class="card">
    <summary class="cursor-pointer font-semibold text-sm"> <?= te('api_tokens.scope_reference') ?></summary>
    <div class="mt-3 grid grid-cols-2 gap-1 text-xs">
      <?php foreach ($scopes as $slug => $desc): ?>
        <div class="flex gap-2"><code class="font-mono text-brand-800 w-40 flex-shrink-0"><?= e($slug) ?></code><span class="text-muted"><?= e($desc) ?></span></div>
      <?php endforeach; ?>
    </div>
  </details>
</div>
