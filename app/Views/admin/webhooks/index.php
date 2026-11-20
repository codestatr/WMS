<?php /* Webhooks management */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800">Webhooks</h2>
  </div>

  <!-- New secret alert -->
  <?php if ($newSecret): ?>
    <div role="alert" class="rounded-md border border-green-200 bg-green-50 p-4 space-y-2">
      <p class="font-semibold text-green-800"><?= ui_icon('refresh') ?> Secret rotated - copy it now. It will not be shown again.</p>
      <code class="font-mono text-sm bg-white border border-green-300 rounded px-3 py-2 block break-all select-all">
        <?= e($newSecret) ?>
      </code>
    </div>
  <?php endif; ?>

  <!-- Create form -->
  <?php if ($gate?->allows('api_tokens.manage')): ?>
    <div class="card space-y-4">
      <h3 class="font-semibold text-sm"><?= t('common.auto.add_webhook') ?></h3>
      <form method="POST" action="/webhooks" class="space-y-3" novalidate>
        <?= csrf_field() ?>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="form-label text-xs">Name *</label>
            <input type="text" name="name" class="form-input" required maxlength="150" placeholder="e.g. ERP Integration">
          </div>
          <div>
            <label class="form-label text-xs">HTTPS Endpoint URL *</label>
            <input type="url" name="url" class="form-input" required placeholder="https://example.com/webhook">
          </div>
        </div>
        <div>
          <label class="form-label text-xs mb-2"><?= t('common.auto.subscribe_to_events') ?></label>
          <div class="flex flex-wrap gap-2">
            <?php foreach ($events as $slug => $desc): ?>
              <label class="flex items-center gap-1 text-xs cursor-pointer border border-surface rounded px-2 py-1 hover:bg-surface-tint">
                <input type="checkbox" name="events[]" value="<?= e($slug) ?>">
                <?= e($slug) ?>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="flex gap-3 items-end">
          <div>
            <label class="form-label text-xs">Timeout (s)</label>
            <input type="number" name="timeout_seconds" class="form-input w-20" value="10" min="5" max="30">
          </div>
          <button type="submit" class="btn-primary"><?= t('common.auto.add_webhook') ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <!-- Webhook list -->
  <?php if (empty($webhooks)): ?>
    <div class="card p-8 text-center text-muted">
      <?= ui_icon('link', 'ui-icon text-4xl') ?>
      <p class="mt-2">No webhooks configured.</p>
    </div>
  <?php else: ?>
    <div class="space-y-3">
      <?php foreach ($webhooks as $w): ?>
        <div class="card space-y-3">
          <div class="flex items-start justify-between gap-4 flex-wrap">
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2 flex-wrap">
                <span class="badge <?= $w['is_active'] ? 'badge-success' : 'badge-neutral' ?> text-xs">
                  <?= $w['is_active'] ? 'Active' : 'Paused' ?>
                </span>
                <?php if ((int)$w['failed_count'] > 0): ?>
                  <span class="badge badge-danger text-xs"><?= (int)$w['failed_count'] ?> failed</span>
                <?php endif; ?>
                <span class="font-semibold"><?= e($w['name']) ?></span>
              </div>
              <p class="font-mono text-xs text-muted mt-1 truncate"><?= e($w['url']) ?></p>
              <div class="flex flex-wrap gap-1 mt-1">
                <?php foreach ($w['events_arr'] as $ev): ?>
                  <span class="badge badge-info text-xs font-mono"><?= e($ev) ?></span>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="flex gap-2 flex-shrink-0">
              <a href="/webhooks/<?= (int)$w['id'] ?>/deliveries" class="btn-secondary text-xs">
                Deliveries (<?= number_format((int)$w['total_deliveries']) ?>)
              </a>
              <?php if ($gate?->allows('api_tokens.manage')): ?>
                <form method="POST" action="/webhooks/<?= (int)$w['id'] ?>/rotate-secret" class="inline">
                  <?= csrf_field() ?>
                  <button class="btn-secondary text-xs"
                          data-confirm="Rotate signing secret? Update your endpoint to use the new secret.">
                    <?= ui_icon('refresh') ?> Rotate Secret
                  </button>
                </form>
                <form method="POST" action="/webhooks/<?= (int)$w['id'] ?>/delete" class="inline">
                  <?= csrf_field() ?>
                  <button class="btn-danger text-xs" data-confirm="Delete this webhook?">Delete</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <p class="text-xs text-muted">
    Webhook payloads are signed with HMAC-SHA256. Verify the <code>X-WMS-Signature</code> header on your endpoint.
    See <a href="/api-tokens" class="text-link underline"><?= t('common.auto.api_tokens') ?></a> to generate keys for polling the API.
  </p>
</div>
