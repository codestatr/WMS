<?php /* Driver profile + safety records */ ?>
<div class="max-w-3xl space-y-6">
  <div class="flex items-start justify-between gap-4 flex-wrap">
    <div>
      <nav class="text-sm text-muted mb-1"><a href="/drivers" class="hover:text-primary">Drivers</a> / <span><?= e($driver['name']) ?></span></nav>
      <h2 class="text-xl font-bold text-brand-800"><?= e($driver['name']) ?></h2>
    </div>
    <?php if ($gate?->allows('drivers.manage')): ?>
      <a href="/drivers/<?= (int)$driver['id'] ?>/edit" class="btn-secondary text-sm"><?= te('action.edit') ?></a>
    <?php endif; ?>
  </div>

  <div class="card">
    <dl class="grid grid-cols-2 sm:grid-cols-3 gap-x-8 gap-y-3 text-sm">
      <?php foreach ([
        ['Phone',$driver['phone']??$driver['user_phone']??'-'],
        ['Email',$driver['email']??'-'],
        ['Licence No',$driver['licence_number']??'-'],
        ['Licence Expiry',substr($driver['licence_expiry']??'-',0,10)],
        ['Licence Class',$driver['licence_class']??'-'],
        ['Status',ucfirst($driver['status'])],
        ['Emergency Contact',$driver['emergency_contact_name']??'-'],
        ['Emergency Phone',$driver['emergency_contact_phone']??'-'],
      ] as [$lbl,$val]):?>
        <div><dt class="text-muted"><?= e($lbl) ?></dt><dd class="font-medium"><?= e((string)$val) ?></dd></div>
      <?php endforeach; ?>
    </dl>
  </div>

  <!-- Safety records -->
  <div class="card p-0">
    <div class="flex items-center justify-between px-4 py-3 border-b border-surface">
      <h3 class="font-semibold">Safety Records (PPE, Training, Medical)</h3>
      <?php if ($gate?->allows('drivers.manage')): ?>
        <button type="button" class="btn-secondary text-sm" onclick="document.getElementById('safety-form').classList.toggle('hidden')">+ Add</button>
      <?php endif; ?>
    </div>
    <form id="safety-form" method="POST" action="/drivers/<?= (int)$driver['id'] ?>/safety"
          enctype="multipart/form-data" class="hidden p-4 border-b border-surface bg-surface-tint">
      <?= csrf_field() ?>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
          <label class="form-label text-xs">Type *</label>
          <select name="type" class="form-input" required>
            <option value="ppe_issue"><?= t('common.auto.ppe_issue') ?></option>
            <option value="training">Training</option>
            <option value="medical">Medical</option>
          </select>
        </div>
        <div>
          <label class="form-label text-xs">Issued Date *</label>
          <input type="date" name="issued_at" value="<?= date('Y-m-d') ?>" class="form-input" required>
        </div>
        <div>
          <label class="form-label text-xs">Expires</label>
          <input type="date" name="expires_at" class="form-input">
        </div>
        <div class="md:col-span-2">
          <label class="form-label text-xs">Description *</label>
          <input type="text" name="description" class="form-input" required>
        </div>
        <div>
          <label class="form-label text-xs">Document (PDF/image)</label>
          <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp" class="form-input">
        </div>
      </div>
      <button type="submit" class="btn-primary text-sm mt-2"><?= te('action.save') ?></button>
    </form>
    <?php if (empty($safety)): ?>
      <p class="px-4 py-4 text-muted text-sm text-center"><?= te('general.no_results') ?></p>
    <?php else: ?>
      <table class="table-brand text-sm">
        <thead><tr><th>Type</th><th><?= t('common.auto.description') ?></th><th>Issued</th><th>Expires</th><th>Doc</th><th>By</th></tr></thead>
        <tbody>
          <?php foreach ($safety as $s): ?>
            <?php $exp = $s['expires_at'] ? new DateTime($s['expires_at']) : null; $alert = $exp && $exp->diff(new DateTime())->days <= 30 && $exp >= new DateTime(); ?>
            <tr>
              <td class="font-medium"><?= e(ucwords(str_replace('_',' ',$s['type']))) ?></td>
              <td><?= e($s['description']) ?></td>
              <td><?= e(substr($s['issued_at'],0,10)) ?></td>
              <td class="<?= $alert ? 'text-amber-700 font-semibold' : '' ?>">
                <?= e(substr($s['expires_at']??'-',0,10)) ?><?= $alert ? ui_icon('alert') : '' ?>
              </td>
              <td><?php if ($s['document_path']): ?>
                <a href="/storage/<?= e($s['document_path']) ?>" target="_blank" class="text-link text-xs hover:underline"><?= ui_icon('file') ?> View</a>
              <?php else: ?>-<?php endif; ?></td>
              <td class="text-xs"><?= e($s['issued_by_name']??'-') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
