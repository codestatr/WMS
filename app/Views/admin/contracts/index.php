<?php
$statusColors = ['active'=>'badge-success','expired'=>'badge-neutral','cancelled'=>'badge-danger','draft'=>'badge-warning'];
?>
<div class="max-w-3xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/customers/<?= (int) $customer['id'] ?>" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>

  <!-- Contracts list -->
  <div class="card p-0">
    <div class="px-4 py-3 border-b border-surface"><h3 class="font-semibold"><?= t('common.auto.contracts') ?></h3></div>
    <?php if (empty($contracts)): ?>
      <p class="px-4 py-6 text-muted text-center"><?= te('general.no_results') ?></p>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Title</th><th>Start</th><th>End</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($contracts as $c): ?>
            <tr>
              <td class="font-medium"><?= e($c['title']) ?></td>
              <td class="text-sm"><?= e(substr($c['start_date'] ?? '-', 0, 10)) ?></td>
              <td class="text-sm"><?= e(substr($c['end_date'] ?? 'Open', 0, 10)) ?></td>
              <td>
                <span class="badge <?= $statusColors[$c['status']] ?? 'badge-neutral' ?>">
                  <?= e(ucfirst($c['status'])) ?>
                </span>
              </td>
              <td class="text-end">
                <?php if ($c['signed_doc_path']): ?>
                  <a href="/storage/<?= e($c['signed_doc_path']) ?>" target="_blank"
                     class="text-sm text-link hover:underline me-3"><?= ui_icon('file') ?> Doc</a>
                <?php endif; ?>
                <?php if ($c['status'] === 'active' && $gate?->allows('subscriptions.manage')): ?>
                  <form method="POST" action="/customers/<?= (int) $customer['id'] ?>/contracts/<?= (int) $c['id'] ?>/renew" class="inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="text-sm text-link hover:underline">Renew</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>

  <!-- New contract form -->
  <?php if ($gate?->allows('subscriptions.manage')): ?>
  <div class="card space-y-4">
    <h3 class="font-semibold border-b border-surface pb-2">+ New Contract</h3>
    <form method="POST" action="/customers/<?= (int) $customer['id'] ?>/contracts"
          enctype="multipart/form-data" novalidate>
      <?= csrf_field() ?>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="col-span-2">
          <label for="c_title" class="form-label">Title *</label>
          <input type="text" id="c_title" name="title" class="form-input" required>
        </div>
        <div>
          <label for="c_start" class="form-label">Start Date *</label>
          <input type="date" id="c_start" name="start_date" value="<?= date('Y-m-d') ?>" class="form-input" required>
        </div>
        <div>
          <label for="c_end" class="form-label">End Date</label>
          <input type="date" id="c_end" name="end_date" class="form-input">
        </div>
        <div>
          <label for="c_volume" class="form-label">Agreed Volume (tonnes/month)</label>
          <input type="number" id="c_volume" name="agreed_volume" step="0.01" class="form-input" min="0">
        </div>
        <div>
          <label for="c_reminder" class="form-label"><?= t('common.auto.renewal_reminder_days') ?></label>
          <input type="number" id="c_reminder" name="renewal_reminder_days" value="30" class="form-input" min="0">
        </div>
        <div class="col-span-2">
          <label for="c_doc" class="form-label">Signed Document (PDF/Image)</label>
          <input type="file" id="c_doc" name="signed_doc" class="form-input" accept=".pdf,.jpg,.jpeg,.png">
        </div>
        <div class="col-span-2">
          <label for="c_notes" class="form-label">Notes</label>
          <textarea id="c_notes" name="notes" rows="2" class="form-input"></textarea>
        </div>
      </div>
      <button type="submit" class="btn-primary mt-2"><?= te('action.save') ?></button>
    </form>
  </div>
  <?php endif; ?>

</div>
