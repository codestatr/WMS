<?php
$statusColors = ['current'=>'badge-success','expiring_soon'=>'badge-warning',
                 'expired'=>'badge-danger','pending'=>'badge-warning','exempted'=>'badge-neutral'];
$statusIcons  = ['current'=>'check','expiring_soon'=>'alert','expired'=>'close','pending'=>'clock','exempted'=>'circle'];
?>
<div class="max-w-2xl space-y-6">

  <div class="flex items-start justify-between gap-4 flex-wrap">
    <div>
      <nav class="text-sm text-muted mb-1">
        <a href="/compliance" class="hover:text-primary"><?= t('common.auto.compliance_register') ?></a>
        <span aria-hidden="true" class="mx-1">/</span>
        <span><?= e($instance['template_name']) ?></span>
      </nav>
      <h2 class="text-xl font-bold text-brand-800"><?= e($instance['template_name']) ?></h2>
      <span class="badge <?= $statusColors[$instance['status']] ?? 'badge-neutral' ?> mt-1">
        <?= ui_icon($statusIcons[$instance['status']] ?? 'circle') ?>
        <?= e(ucwords(str_replace('_', ' ', $instance['status']))) ?>
      </span>
    </div>
    <?php if ($gate?->allows('compliance.manage')): ?>
      <div class="flex gap-2">
        <button type="button" class="btn-secondary text-sm"
                onclick="document.getElementById('edit-form').classList.toggle('hidden')">
          <?= te('action.edit') ?>
        </button>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($instance['verify_note']): ?>
    <div class="panel-tint border-amber-400 text-amber-900 text-sm">
      <strong><?= ui_icon('search') ?> Verification required:</strong> <?= e($instance['verify_note']) ?>
    </div>
  <?php endif; ?>

  <!-- Detail -->
  <div class="card">
    <dl class="grid grid-cols-2 gap-x-8 gap-y-3 text-sm">
      <?php foreach ([
        ['Category',       ucfirst($instance['category'] ?? '-')],
        ['Licence Number', $instance['licence_number'] ?? '-'],
        ['Issue Date',     substr($instance['issue_date']   ?? '-', 0, 10)],
        ['Expiry Date',    substr($instance['expiry_date']  ?? '-', 0, 10)],
        ['Reference',      $instance['reference_type'] ? ucfirst($instance['reference_type']).' #'.($instance['reference_id']??'') : 'General'],
      ] as [$lbl, $val]):?>
        <div><dt class="text-muted"><?= e($lbl) ?></dt><dd class="font-medium"><?= e((string)$val) ?></dd></div>
      <?php endforeach; ?>
      <?php if ($instance['notes']): ?>
        <div class="col-span-2">
          <dt class="text-muted">Notes</dt>
          <dd class="whitespace-pre-wrap"><?= e($instance['notes']) ?></dd>
        </div>
      <?php endif; ?>
    </dl>
  </div>

  <!-- Inline edit form (hidden by default) -->
  <form id="edit-form" method="POST" action="/compliance/<?= (int)$instance['id'] ?>"
        class="card space-y-4 hidden">
    <?= csrf_field() ?>
    <input type="hidden" name="_method" value="PUT">
    <h3 class="font-semibold border-b border-surface pb-2"><?= te('action.edit') ?></h3>
    <div class="grid grid-cols-2 gap-4">
      <div>
        <label class="form-label text-xs"><?= t('common.auto.licence_number') ?></label>
        <input type="text" name="licence_number" value="<?= e($instance['licence_number'] ?? '') ?>" class="form-input">
      </div>
      <div>
        <label class="form-label text-xs">Status</label>
        <select name="status" class="form-input">
          <?php foreach (['pending','current','expiring_soon','expired','exempted'] as $s): ?>
            <option value="<?= e($s) ?>" <?= $instance['status'] === $s ? 'selected' : '' ?>>
              <?= e(ucwords(str_replace('_', ' ', $s))) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="form-label text-xs"><?= t('common.auto.issue_date') ?></label>
        <input type="date" name="issue_date" value="<?= e($instance['issue_date'] ?? '') ?>" class="form-input">
      </div>
      <div>
        <label class="form-label text-xs"><?= t('common.auto.expiry_date') ?></label>
        <input type="date" name="expiry_date" value="<?= e($instance['expiry_date'] ?? '') ?>" class="form-input">
      </div>
    </div>
    <div>
      <label class="form-label text-xs">Notes</label>
      <textarea name="notes" rows="2" class="form-input"><?= e($instance['notes'] ?? '') ?></textarea>
    </div>
    <button type="submit" class="btn-primary text-sm"><?= te('action.save') ?></button>
  </form>

  <!-- Documents -->
  <div class="card p-0">
    <div class="px-4 py-3 border-b border-surface flex items-center justify-between">
      <h3 class="font-semibold">Documents (<?= count($docs) ?>)</h3>
      <?php if ($gate?->allows('compliance.manage')): ?>
        <button type="button" class="btn-secondary text-sm"
                onclick="document.getElementById('doc-upload').classList.toggle('hidden')">
          ↑ Upload
        </button>
      <?php endif; ?>
    </div>

    <form id="doc-upload" method="POST" action="/compliance/<?= (int)$instance['id'] ?>/documents"
          enctype="multipart/form-data" class="hidden p-4 border-b border-surface bg-surface-tint">
      <?= csrf_field() ?>
      <div class="flex gap-3 items-end flex-wrap">
        <div class="flex-1">
          <label class="form-label text-xs">File (PDF / image) *</label>
          <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp"
                 class="form-input" required>
        </div>
        <button type="submit" class="btn-primary text-sm"><?= te('action.save') ?></button>
      </div>
    </form>

    <?php if (empty($docs)): ?>
      <p class="px-4 py-4 text-muted text-sm text-center"><?= te('general.no_results') ?></p>
    <?php else: ?>
      <table class="table-brand text-sm">
        <thead><tr><th>Filename</th><th><?= t('common.auto.uploaded_by') ?></th><th>Date</th><th><span class="sr-only">Download</span></th></tr></thead>
        <tbody>
          <?php foreach ($docs as $d): ?>
            <tr>
              <td><?= e($d['name']) ?></td>
              <td><?= e($d['uploaded_by_name'] ?? '-') ?></td>
              <td><?= e(substr($d['uploaded_at'], 0, 10)) ?></td>
              <td class="text-end">
                <a href="/storage/<?= e($d['file_path']) ?>" target="_blank"
                   class="text-sm text-link hover:underline"><?= ui_icon('file') ?> <?= te('action.download') ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
