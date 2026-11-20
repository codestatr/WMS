<?php
$today    = date('Y-m-d');
$expired  = $permit['expiry_date'] < $today;
$daysLeft = (new DateTime($today))->diff(new DateTime($permit['expiry_date']))->days * ($expired ? -1 : 1);
$statusColors = ['active'=>'badge-success','expired'=>'badge-danger','suspended'=>'badge-warning','pending'=>'badge-neutral'];
?>
<div class="max-w-xl space-y-5">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div>
      <div class="flex items-center gap-3"><a href="/permits" class="text-muted hover:text-base">← Permits</a></div>
      <h2 class="text-xl font-bold text-brand-800 mt-1"><?= e($permit['permit_type']) ?></h2>
      <p class="font-mono text-sm text-muted"><?= e($permit['permit_number']) ?></p>
    </div>
    <div class="flex gap-2">
      <?php if ($gate?->allows('permits.manage')): ?>
        <a href="/permits/<?= (int)$permit['id'] ?>/edit" class="btn-secondary text-sm">Edit</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Expiry alert -->
  <?php if ($expired): ?>
    <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
      This permit expired <?= abs($daysLeft) ?> day<?= abs($daysLeft)!==1?'s':'' ?> ago. Please renew immediately.
    </div>
  <?php elseif ($daysLeft <= 30): ?>
    <div class="rounded-md border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800">
      Expires in <?= $daysLeft ?> day<?= $daysLeft!==1?'s':'' ?>.
    </div>
  <?php endif; ?>

  <div class="card">
    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
      <dt class="text-muted">Status</dt>
      <dd><span class="badge <?= $statusColors[$permit['status']] ?? 'badge-neutral' ?>"><?= e(ucfirst($permit['status'])) ?></span></dd>
      <dt class="text-muted"><?= t('common.auto.issuing_authority') ?></dt><dd><?= e($permit['issuing_authority'] ?? '-') ?></dd>
      <dt class="text-muted">Issued</dt>           <dd><?= e(substr($permit['issued_date'] ?? '-', 0, 10)) ?></dd>
      <dt class="text-muted">Expires</dt>          <dd class="<?= $expired?'text-red-600 font-bold':($daysLeft<=30?'text-orange-600 font-medium':'') ?>"><?= e(substr($permit['expiry_date'],0,10)) ?></dd>
      <dt class="text-muted">Holder</dt>           <dd><?= e($permit['holder_name'] ?? '-') ?> (<?= e(ucfirst($permit['holder_type'] ?? '')) ?>)</dd>
      <dt class="text-muted">Reminder</dt>         <dd><?= (int)$permit['reminder_days'] ?> days before expiry</dd>
      <?php if ($permit['notes']): ?><dt class="text-muted">Notes</dt><dd><?= e($permit['notes']) ?></dd><?php endif; ?>
    </dl>
  </div>

  <!-- Renew form -->
  <?php if ($gate?->allows('permits.manage')): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm"><?= t('common.auto.renew_permit') ?></h3>
      <form method="POST" action="/permits/<?= (int)$permit['id'] ?>/renew" class="grid grid-cols-2 gap-3 items-end">
        <?= csrf_field() ?>
        <div>
          <label class="form-label text-xs">New Expiry Date *</label>
          <input type="date" name="expiry_date" class="form-input" required
                 min="<?= $today ?>">
        </div>
        <div>
          <label class="form-label text-xs">New Permit Number (if changed)</label>
          <input type="text" name="permit_number" class="form-input" placeholder="Optional">
        </div>
        <div class="col-span-2 flex justify-end">
          <button type="submit" class="btn-primary">Renew</button>
        </div>
      </form>
    </div>

    <form method="POST" action="/permits/<?= (int)$permit['id'] ?>/delete" class="text-end">
      <?= csrf_field() ?>
      <button class="btn-danger text-sm" data-confirm="Delete this permit record?">Delete</button>
    </form>
  <?php endif; ?>
</div>
