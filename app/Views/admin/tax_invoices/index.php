<?php
$statusColors = [
    'pending'    => 'badge-warning',
    'processing' => 'badge-info',
    'submitted'  => 'badge-info',
    'accepted'   => 'badge-success',
    'failed'     => 'badge-danger',
    'rejected'   => 'badge-danger',
];
$stats = $result['stats'] ?? [];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800">eTIMS / Tax Invoice Queue</h2>
    <div class="flex gap-2">
      <?php if ($gate?->allows('settings.manage')): ?>
        <form method="POST" action="/tax-invoices/process"><?= csrf_field() ?>
          <button class="btn-primary text-sm"><?= ui_icon('play') ?> <?= t('common.auto.process_batch') ?></button>
        </form>
        <form method="POST" action="/tax-invoices/poll"><?= csrf_field() ?>
          <button class="btn-secondary text-sm"><?= ui_icon('refresh') ?> <?= t('common.auto.poll_status') ?></button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Stats strip -->
  <div class="grid grid-cols-5 gap-3">
    <?php foreach ([
      ['Pending',    (int)($stats['pending']    ?? 0), 'text-yellow-700'],
      ['Submitted',  (int)($stats['submitted']  ?? 0), 'text-blue-700'],
      ['Accepted',   (int)($stats['accepted']   ?? 0), 'text-green-700'],
      ['Failed',     (int)($stats['failed']     ?? 0), 'text-red-700'],
      ['Rejected',   (int)($stats['rejected']   ?? 0), 'text-red-900'],
    ] as [$lbl, $val, $cls]): ?>
      <div class="card text-center">
        <p class="text-2xl font-bold <?= $cls ?>"><?= $val ?></p>
        <p class="text-xs text-muted"><?= $lbl ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Status filter -->
  <div class="flex gap-2 text-sm flex-wrap">
    <?php foreach (['' => 'All', 'pending' => 'Pending', 'failed' => 'Failed', 'submitted' => 'Submitted', 'accepted' => 'Accepted', 'rejected' => 'Rejected'] as $val => $lbl): ?>
      <a href="/tax-invoices<?= $val ? '?status='.$val : '' ?>"
         class="px-3 py-1 rounded-sm border <?= ($filters['status'] ?? '') === $val ? 'bg-brand-800 text-white border-brand-800' : 'border-surface hover:bg-surface-tint' ?>">
        <?= e($lbl) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('file', 'ui-icon text-4xl') ?>
        <p class="mt-2">No queue entries found.</p>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th>Invoice #</th>
            <th>Customer</th>
            <th class="text-end">Amount</th>
            <th>Status</th>
            <th><?= t('common.auto.provider_ref') ?></th>
            <th>Retries</th>
            <th><?= t('common.auto.next_retry') ?></th>
            <th>Error</th>
            <th><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['data'] as $row): ?>
            <tr>
              <td class="font-mono text-sm">
                <a href="/invoices/<?= (int)$row['invoice_id'] ?>" class="text-link hover:underline">
                  <?= e($row['invoice_number'] ?? '#'.$row['invoice_id']) ?>
                </a>
              </td>
              <td class="text-sm"><?= e($row['customer_name'] ?? '-') ?></td>
              <td class="text-end text-sm"><?= format_money((int)($row['total_minor'] ?? 0), $row['currency_code'] ?? 'KES') ?></td>
              <td>
                <span class="badge <?= $statusColors[$row['status']] ?? 'badge-neutral' ?> text-xs">
                  <?= e(ucfirst($row['status'])) ?>
                </span>
              </td>
              <td class="font-mono text-xs text-muted"><?= e($row['provider_ref'] ?? '-') ?></td>
              <td class="text-center text-sm"><?= (int)$row['retry_count'] ?></td>
              <td class="text-xs text-muted"><?= e(substr($row['next_retry_at'] ?? '', 0, 16)) ?></td>
              <td class="text-xs text-red-600 max-w-xs">
                <span class="truncate block" title="<?= e($row['error_message'] ?? '') ?>">
                  <?= e(mb_strimwidth($row['error_message'] ?? '', 0, 60, '…')) ?>
                </span>
              </td>
              <td class="text-end">
                <?php if ($row['status'] === 'failed' && $gate?->allows('settings.manage')): ?>
                  <form method="POST" action="/tax-invoices/<?= (int)$row['id'] ?>/retry" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-link hover:underline">Retry</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($result['last_page'] > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span>Page <?= $result['page'] ?> of <?= $result['last_page'] ?></span>
          <div class="flex gap-1">
            <?php for ($p = max(1,$result['page']-2); $p <= min($result['last_page'],$result['page']+2); $p++): ?>
              <a href="?page=<?= $p ?><?= !empty($filters['status']) ? '&status='.urlencode($filters['status']) : '' ?>"
                 class="px-3 py-1 rounded border <?= $p===$result['page']?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <p class="text-xs text-muted">
    [VERIFY] KRA eTIMS credentials in <a href="/settings?tab=integrations" class="text-link underline">Settings → Integrations</a> before enabling production submissions.
  </p>
</div>
