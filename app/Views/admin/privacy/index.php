<?php /* Privacy & Data Protection */ ?>
<div class="space-y-5">
  <h2 class="text-xl font-bold text-brand-800">Privacy &amp; Data Protection</h2>
  <p class="text-sm text-muted">
    [VERIFY] Compliance with the Kenya Data Protection Act 2019 and any applicable local regulations
    before processing export or erasure requests. Erasure is irreversible.
  </p>

  <!-- New request form -->
  <?php if ($gate?->allows('privacy.manage')): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.log_new_data_request') ?></h3>
      <form method="POST" action="/privacy/requests" class="flex flex-wrap gap-3 items-end">
        <?= csrf_field() ?>
        <div>
          <label class="form-label text-xs">Customer ID *</label>
          <input type="number" name="customer_id" class="form-input w-32" required min="1">
        </div>
        <div>
          <label class="form-label text-xs"><?= t('common.auto.request_type') ?></label>
          <select name="type" class="form-input">
            <option value="export">Data Export (Access)</option>
            <option value="erasure">Erasure (Right to be Forgotten)</option>
          </select>
        </div>
        <button type="submit" class="btn-primary text-sm"><?= t('common.auto.log_request') ?></button>
      </form>
    </div>
  <?php endif; ?>

  <!-- Data request queue -->
  <div class="card p-0 overflow-x-auto">
    <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('common.auto.data_requests') ?></div>
    <?php if (empty($requests)): ?>
      <div class="p-8 text-center text-muted">No data requests logged.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr><th>ID</th><th>Customer</th><th>Type</th><th>Status</th><th><?= t('common.auto.requested') ?></th><th><?= t('common.auto.completed') ?></th><th><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody>
          <?php foreach ($requests as $req): ?>
            <tr>
              <td class="text-sm"><?= (int)$req['id'] ?></td>
              <td>
                <p class="text-sm font-medium"><?= e($req['customer_name'] ?? '#'.$req['customer_id']) ?></p>
                <p class="font-mono text-xs text-muted"><?= e($req['customer_phone'] ?? '') ?></p>
              </td>
              <td>
                <span class="badge <?= $req['type']==='erasure'?'badge-danger':'badge-info' ?> text-xs">
                  <?= e(ucfirst($req['type'])) ?>
                </span>
              </td>
              <td>
                <span class="badge <?= $req['status']==='completed'?'badge-success':(in_array($req['status'], ['received', 'in_progress'], true)?'badge-warning':'badge-neutral') ?> text-xs">
                  <?= e(ucfirst($req['status'])) ?>
                </span>
              </td>
              <td class="text-xs text-muted"><?= e(substr($req['requested_at'] ?? $req['created_at'],0,10)) ?></td>
              <td class="text-xs text-muted"><?= $req['completed_at'] ? e(substr($req['completed_at'],0,10)) : '-' ?></td>
              <td class="text-end">
                <?php if (in_array($req['status'], ['received', 'in_progress'], true) && $gate?->allows('privacy.manage')): ?>
                  <?php if ($req['type']==='export'): ?>
                    <a href="/privacy/customers/<?= (int)$req['customer_id'] ?>/export"
                       class="text-xs text-link hover:underline">↓ Export</a>
                  <?php else: ?>
                    <form method="POST" action="/privacy/customers/<?= (int)$req['customer_id'] ?>/erase" class="inline">
                      <?= csrf_field() ?>
                      <button class="text-xs text-red-600 hover:underline"
                              data-confirm="IRREVERSIBLE: anonymise all PII for this customer?">Erase</button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <!-- Consent log -->
  <div class="card p-0 overflow-x-auto">
    <div class="px-4 py-3 border-b border-surface font-semibold text-sm">Consent Log (recent 30)</div>
    <?php if (empty($consents)): ?>
      <div class="p-6 text-center text-muted">No consent records.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Customer</th><th>Purpose</th><th>Granted</th><th>Channel</th><th>Version</th><th>Date</th></tr></thead>
        <tbody>
          <?php foreach ($consents as $c): ?>
            <tr>
              <td class="text-sm"><?= e($c['customer_name'] ?? '#'.$c['customer_id']) ?></td>
              <td class="text-sm"><?= e($c['purpose']) ?></td>
              <td>
                <span class="badge <?= $c['granted']?'badge-success':'badge-danger' ?> text-xs">
                  <?= $c['granted'] ? 'Yes' : 'No (withdrawn)' ?>
                </span>
              </td>
              <td class="text-xs text-muted"><?= e($c['channel'] ?? '-') ?></td>
              <td class="text-xs text-muted"><?= e($c['version'] ?? '-') ?></td>
              <td class="text-xs text-muted"><?= e(substr($c['created_at'],0,10)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
