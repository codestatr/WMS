<?php
$statusColors = ['submitted'=>'badge-warning','confirmed'=>'badge-success','rejected'=>'badge-danger'];
$submitted = (int)$handover['amount_submitted_minor'];
$confirmed = (int)($handover['amount_confirmed_minor'] ?? 0);
$variance  = $confirmed - $submitted;
?>
<div class="max-w-xl space-y-5">
  <div class="flex items-center gap-3">
    <a href="/cash-handovers" class="text-muted hover:text-base">← <?= te('cash.heading') ?></a>
    <span class="badge <?= $statusColors[$handover['status']] ?? 'badge-neutral' ?>"><?= e(ucfirst($handover['status'])) ?></span>
  </div>

  <div class="card space-y-3">
    <h2 class="font-semibold text-brand-800">Handover #<?= (int)$handover['id'] ?></h2>
    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
      <dt class="text-muted"><?= te('common.driver') ?></dt>      <dd class="font-medium"><?= e($handover['driver_name'] ?? '-') ?></dd>
      <dt class="text-muted"><?= te('common.phone') ?></dt>       <dd class="font-mono"><?= e($handover['driver_phone'] ?? '-') ?></dd>
      <dt class="text-muted"><?= te('common.date') ?></dt>        <dd><?= e(substr($handover['handover_date'],0,10)) ?></dd>
      <dt class="text-muted"><?= te('cash.odometer') ?></dt>    <dd><?= $handover['odometer_end'] ? number_format((int)$handover['odometer_end']) . ' km' : '-' ?></dd>
      <dt class="text-muted"><?= te('cash.submitted') ?></dt>   <dd class="font-medium"><?= format_money($submitted,$currency) ?></dd>
      <dt class="text-muted"><?= te('cash.confirmed') ?></dt>   <dd class="font-medium <?= $confirmed ? '' : 'text-muted' ?>"><?= $confirmed ? format_money($confirmed,$currency) : '-' ?></dd>
      <?php if ($confirmed): ?>
      <dt class="text-muted"><?= te('cash.variance') ?></dt>    <dd class="font-medium <?= $variance < 0 ? 'text-red-600' : ($variance > 0 ? 'text-green-700' : '') ?>"><?= ($variance>=0?'+':'') . format_money($variance,$currency) ?></dd>
      <?php endif; ?>
      <dt class="text-muted"><?= te('cash.confirmed_by') ?></dt><dd><?= e($handover['confirmed_by_name'] ?? '-') ?></dd>
      <?php if ($handover['notes']): ?>
      <dt class="text-muted"><?= te('common.notes') ?></dt>       <dd><?= e($handover['notes']) ?></dd>
      <?php endif; ?>
      <?php if ($handover['confirm_notes']): ?>
      <dt class="text-muted"><?= te('cash.confirm_notes') ?></dt><dd><?= e($handover['confirm_notes']) ?></dd>
      <?php endif; ?>
    </dl>
  </div>

  <!-- Supervisor actions -->
  <?php if ($handover['status']==='submitted' && $gate?->allows('cash.confirm')): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm"> <?= te('cash.confirm_handover') ?></h3>
      <form method="POST" action="/cash-handovers/<?= (int)$handover['id'] ?>/confirm" class="space-y-3">
        <?= csrf_field() ?>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="form-label"><?= te('cash.actual_counted') ?> (<?= e($currency) ?>)</label>
            <input type="number" name="amount_confirmed" step="0.01" min="0"
                   value="<?= number_format($submitted/100, 2, '.', '') ?>"
                   class="form-input" required>
          </div>
          <div>
            <label class="form-label">Notes</label>
            <input type="text" name="confirm_notes" class="form-input" placeholder="<?= te('common.optional') ?>">
          </div>
        </div>
        <div class="flex gap-3">
          <button type="submit" class="btn-primary"> <?= te('action.confirm') ?></button>
        </div>
      </form>

      <form method="POST" action="/cash-handovers/<?= (int)$handover['id'] ?>/reject" class="flex gap-3">
        <?= csrf_field() ?>
        <input type="text" name="reason" class="form-input flex-1" placeholder="<?= te('cash.rejection_reason') ?>" required>
        <button type="submit" class="btn-danger"
                data-confirm="<?= e(te('cash.confirm_reject')) ?>"> <?= te('action.reject') ?></button>
      </form>
    </div>
  <?php endif; ?>
</div>
