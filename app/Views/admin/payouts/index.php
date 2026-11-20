<?php
$statusColors = [
  'draft'            => 'badge-neutral',
  'pending_approval' => 'badge-warning',
  'approved'         => 'badge-info',
  'processing'       => 'badge-info',
  'paid'             => 'badge-success',
  'partial'          => 'badge-warning',
  'failed'           => 'badge-danger',
];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.payout_batches') ?></h2>
    <?php if ($gate?->allows('payouts.manage')): ?>
      <a href="/payouts/create" class="btn-primary">+ New Batch</a>
    <?php endif; ?>
  </div>

  <!-- Summary strip -->
  <div class="grid grid-cols-3 gap-3">
    <div class="card text-center">
      <p class="text-lg font-bold text-green-700"><?= format_money((int)($totals['paid_total']??0),$currency) ?></p>
      <p class="text-xs text-muted"><?= t('common.auto.total_paid') ?></p>
    </div>
    <div class="card text-center">
      <p class="text-lg font-bold text-yellow-600"><?= format_money((int)($totals['pending_total']??0),$currency) ?></p>
      <p class="text-xs text-muted"><?= t('common.auto.pending_approval') ?></p>
    </div>
    <div class="card text-center">
      <p class="text-lg font-bold text-red-600"><?= format_money((int)($totals['failed_total']??0),$currency) ?></p>
      <p class="text-xs text-muted">Failed/Partial</p>
    </div>
  </div>

  <!-- Pending earnings awaiting a payout batch -->
  <?php if ((int)($pendingEarningsSummary['earning_count'] ?? 0) > 0): ?>
    <div class="card space-y-3">
      <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
          <h3 class="font-semibold"><?= t('common.auto.pending_collector_earnings') ?></h3>
          <p class="text-sm text-muted mt-1">These earnings are not yet in an approval batch. Create a batch, then submit it for approval before disbursement.</p>
          <p class="text-sm mt-2"><strong><?= (int)$pendingEarningsSummary['earning_count'] ?></strong> unbatched earning(s) · <strong><?= format_money((int)$pendingEarningsSummary['total_minor'], $currency) ?></strong></p>
        </div>
        <?php if ($gate?->allows('payouts.manage')): ?>
          <a href="/payouts/create" class="btn-primary"><?= t('common.auto.review_and_create_payout_batch') ?></a>
        <?php endif; ?>
      </div>
      <div class="overflow-x-auto">
        <table class="table-brand">
          <thead><tr><th>Date</th><th><?= t('common.auto.collector') ?></th><th>Type / reason</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($pendingEarnings as $earning): ?>
              <tr>
                <td class="text-xs text-muted"><?= e(substr($earning['created_at'], 0, 10)) ?></td>
                <td><?php if ($gate?->allows('collectors.view')): ?><a class="text-link hover:underline" href="/collectors/<?= (int)$earning['collector_id'] ?>"><?= e($earning['collector_name']) ?></a><?php else: ?><?= e($earning['collector_name']) ?><?php endif; ?><div class="text-xs text-muted"><?= e($earning['phone']) ?></div></td>
                <td><span><?= e(ucwords(str_replace('_', ' ', $earning['type']))) ?></span><div class="text-xs text-muted"><?= e($earning['description'] ?? '') ?></div></td>
                <td class="text-end font-medium"><?= format_money((int)$earning['amount_minor'], $currency) ?></td>
                <td><span class="badge badge-warning text-xs">Pending · not batched</span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ((int)$pendingEarningsSummary['earning_count'] > count($pendingEarnings)): ?>
        <p class="text-xs text-muted"><?= t('common.auto.showing_the_first') ?><?= count($pendingEarnings) ?> entries. Total includes all <?= (int)$pendingEarningsSummary['earning_count'] ?> pending earnings.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label class="form-label">Status</label>
      <select name="status" class="form-input">
        <option value="">All</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst(str_replace('_',' ',$s))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label"><?= t('common.auto.period_from') ?></label>
      <input type="date" name="from" value="<?= e($filters['from']??'') ?>" class="form-input">
    </div>
    <div>
      <label class="form-label">To</label>
      <input type="date" name="to" value="<?= e($filters['to']??'') ?>" class="form-input">
    </div>
    <button type="submit" class="btn-primary">Filter</button>
    <?php if (array_filter($filters)): ?><a href="/payouts" class="btn-secondary">Clear</a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('money', 'ui-icon text-4xl') ?>
        <p class="mt-2">No payout batches yet.</p>
        <?php if ($gate?->allows('payouts.manage')): ?>
          <a href="/payouts/create" class="btn-primary mt-4 inline-block"><?= t('common.auto.create_first_batch') ?></a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th><?= t('common.auto.reference') ?></th>
            <th>Period</th>
            <th class="text-end">Total</th>
            <th class="text-center">Items</th>
            <th>Status</th>
            <th><?= t('common.auto.created_by') ?></th>
            <th>Created</th>
            <th><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['data'] as $b): ?>
            <tr>
              <td class="font-mono text-sm"><a href="/payouts/<?= (int)$b['id'] ?>" class="text-link hover:underline"><?= e($b['reference']) ?></a></td>
              <td class="text-xs text-muted"><?= e(substr($b['period_start'],0,10)) ?> → <?= e(substr($b['period_end'],0,10)) ?></td>
              <td class="text-end font-medium"><?= format_money((int)$b['total_minor'],$currency) ?></td>
              <td class="text-center text-sm"><?= (int)$b['item_count'] ?></td>
              <td><span class="badge <?= $statusColors[$b['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst(str_replace('_',' ',$b['status']))) ?></span></td>
              <td class="text-xs text-muted"><?= e($b['created_by_name'] ?? '-') ?></td>
              <td class="text-xs text-muted"><?= e(substr($b['created_at'],0,10)) ?></td>
              <td class="text-end">
                <a href="/payouts/<?= (int)$b['id'] ?>" class="text-sm text-link hover:underline">View</a>
                <a href="/payouts/<?= (int)$b['id'] ?>/export" class="text-sm text-link hover:underline ms-2">CSV</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($result['last_page'] > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span>Page <?= $result['page'] ?> of <?= $result['last_page'] ?></span>
          <div class="flex gap-1">
            <?php for ($p=max(1,$result['page']-2); $p<=min($result['last_page'],$result['page']+2); $p++): ?>
              <a href="?page=<?= $p ?>" class="px-3 py-1 rounded border <?= $p===$result['page']?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
