<?php
$statusColors = ['draft'=>'badge-neutral','pending_approval'=>'badge-warning','approved'=>'badge-info',
  'processing'=>'badge-info','paid'=>'badge-success','partial'=>'badge-warning','failed'=>'badge-danger'];
$itemColors   = ['pending'=>'badge-warning','processing'=>'badge-info','paid'=>'badge-success','failed'=>'badge-danger'];
$hasPendingItems = count(array_filter($batch['items'], static fn($item) => $item['status'] === 'pending')) > 0;
?>
<div class="space-y-5">
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div>
      <div class="flex items-center gap-3">
        <a href="/payouts" class="text-muted hover:text-base">← Batches</a>
        <span class="badge <?= $statusColors[$batch['status']] ?? 'badge-neutral' ?>">
          <?= e(ucfirst(str_replace('_',' ',$batch['status']))) ?>
        </span>
      </div>
      <h2 class="text-xl font-bold text-brand-800 mt-1"><?= e($batch['reference']) ?></h2>
      <p class="text-sm text-muted"><?= e(substr($batch['period_start'],0,10)) ?> → <?= e(substr($batch['period_end'],0,10)) ?></p>
    </div>

    <!-- Workflow actions -->
    <div class="flex gap-2 flex-wrap">
      <?php if ($batch['status']==='draft' && $gate?->allows('payouts.manage')): ?>
        <form method="POST" action="/payouts/<?= (int)$batch['id'] ?>/submit"><?= csrf_field() ?>
          <button class="btn-primary text-sm"><?= t('common.auto.submit_for_approval') ?></button>
        </form>
      <?php endif; ?>

      <?php if ($batch['status']==='pending_approval' && $gate?->allows('payouts.approve')): ?>
        <form method="POST" action="/payouts/<?= (int)$batch['id'] ?>/approve"><?= csrf_field() ?>
          <button class="btn-primary text-sm">Approve</button>
        </form>
        <form method="POST" action="/payouts/<?= (int)$batch['id'] ?>/reject" class="flex gap-2">
          <?= csrf_field() ?>
          <input type="text" name="reason" class="form-input text-sm" placeholder="Reason for rejection">
          <button class="btn-danger text-sm">Reject</button>
        </form>
      <?php endif; ?>

      <?php if (($batch['status']==='approved' || ($batch['status']==='processing' && $hasPendingItems)) && $gate?->allows('payouts.approve')): ?>
        <form method="POST" action="/payouts/<?= (int)$batch['id'] ?>/disburse"><?= csrf_field() ?>
          <button class="btn-primary text-sm"
                  data-confirm="<?= $batch['status']==='processing' ? 'Resume disbursement for payout items still pending?' : 'Disburse '.e(format_money((int)$batch['total_minor'],$currency)).' to '.(int)$batch['item_count'].' collectors?' ?>">
            <?= ui_icon($batch['status']==='processing' ? 'refresh' : 'money') ?> <?= $batch['status']==='processing' ? 'Resume Pending Items' : 'Disburse' ?>
          </button>
        </form>
      <?php endif; ?>

      <?php if (in_array($batch['status'],['partial','failed']) && $gate?->allows('payouts.approve')): ?>
        <form method="POST" action="/payouts/<?= (int)$batch['id'] ?>/retry"><?= csrf_field() ?>
          <button class="btn-warning text-sm"><?= ui_icon('refresh') ?> <?= t('common.auto.retry_failed') ?></button>
        </form>
      <?php endif; ?>

      <a href="/payouts/<?= (int)$batch['id'] ?>/export" class="btn-secondary text-sm">↓ CSV</a>
    </div>
  </div>

  <!-- Summary -->
  <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
    <?php foreach ([
      ['Total',    format_money((int)$batch['total_minor'],$currency)],
      ['Items',    (int)$batch['item_count']],
      ['Created By', e($batch['created_by_name'] ?? '-')],
      ['Approved By', e($batch['approved_by_name'] ?? '-')],
    ] as [$lbl,$val]): ?>
      <div class="card text-center">
        <p class="text-lg font-bold text-brand-800"><?= $val ?></p>
        <p class="text-xs text-muted"><?= $lbl ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Items table -->
  <div class="card p-0 overflow-x-auto">
    <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('common.auto.payout_items') ?></div>
    <?php if ($gate?->allows('payouts.approve') && in_array($batch['status'], ['approved','processing','partial','failed'], true)): ?>
      <p class="px-4 py-3 text-sm text-muted">For a transfer completed outside the mobile-money gateway, use <strong><?= t('common.auto.record_manual_payment') ?></strong> on that collector’s row and enter the bank receipt/reference. This updates both the payout item and collector earning to paid.</p>
    <?php endif; ?>
    <table class="table-brand">
      <thead><tr><th><?= t('common.auto.collector') ?></th><th>Phone</th><th class="text-end">Amount</th><th>Status</th><th><?= t('common.auto.payment_method') ?></th><th>Receipt / Provider Ref</th><th>Paid At</th><th><span class="sr-only">Actions</span></th></tr></thead>
      <tbody>
        <?php foreach ($batch['items'] as $item): ?>
          <tr>
            <td><?= e($item['collector_name'] ?? '-') ?></td>
            <td class="font-mono text-sm"><?= e($item['collector_phone'] ?? '-') ?></td>
            <td class="text-end font-medium"><?= format_money((int)$item['amount_minor'],$currency) ?></td>
            <td><span class="badge <?= $itemColors[$item['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst($item['status'])) ?></span></td>
            <td class="text-xs"><?= e(ucwords(str_replace('_', ' ', $item['payment_method'] ?? '—'))) ?></td>
            <td class="font-mono text-xs text-muted"><?= e($item['provider_ref'] ?? '-') ?></td>
            <td class="text-xs text-muted"><?= e(substr($item['paid_at'] ?? '', 0, 16)) ?></td>
            <td class="text-end">
              <?php $manualReconcile = in_array($batch['status'], ['approved','processing','partial','failed'], true)
                  && in_array($item['status'], ['pending','processing','failed'], true); ?>
              <?php if ($manualReconcile && $gate?->allows('payouts.approve')): ?>
                <button type="button" class="text-xs text-link hover:underline"
                        onclick="markPaid(<?= (int)$item['id'] ?>)"><?= t('common.auto.record_manual_payment') ?></button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Mark paid manually modal -->
<dialog id="mark-paid-modal" class="rounded-md shadow-sm p-6 w-full max-w-sm backdrop:bg-black/40">
  <h3 class="font-semibold mb-4"><?= t('common.auto.mark_item_paid_manually') ?></h3>
  <p class="text-sm text-muted mb-3">Confirm only after the transfer has actually been completed. Enter its receipt or payment reference.</p>
  <form method="POST" id="mark-paid-form">
    <?= csrf_field() ?>
    <div class="space-y-3">
      <div>
        <label class="form-label">Method</label>
        <select name="method" class="form-input">
          <option value="bank_transfer"><?= t('common.auto.bank_transfer') ?></option>
          <option value="cash">Cash</option>
          <option value="mobile_money">Mobile Money (manual)</option>
        </select>
      </div>
      <div>
        <label class="form-label">Reference / Receipt</label>
        <input type="text" name="reference" class="form-input" placeholder="TXN ref or receipt number" maxlength="200" required>
      </div>
    </div>
    <div class="flex justify-end gap-3 mt-4">
      <button type="button" onclick="document.getElementById('mark-paid-modal').close()" class="btn-secondary">Cancel</button>
      <button type="submit" class="btn-primary"><?= t('common.auto.confirm_paid') ?></button>
    </div>
  </form>
</dialog>

<script>
function markPaid(itemId) {
  const form = document.getElementById('mark-paid-form');
  form.action = '/payouts/<?= (int)$batch['id'] ?>/items/' + itemId + '/paid';
  document.getElementById('mark-paid-modal').showModal();
}
</script>
