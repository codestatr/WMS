<?php
$statusColors = ['sent'=>'badge-info','overdue'=>'badge-danger','paid'=>'badge-success','partially_paid'=>'badge-warning','draft'=>'badge-neutral','void'=>'badge-neutral'];
?>
<div class="space-y-4">
  <h1 class="text-xl font-bold text-brand-800"><?= t('common.auto.my_invoices') ?></h1>

  <?php if (empty($invoices)): ?>
    <div class="bg-white rounded-md border border-gray-200 p-10 text-center text-gray-400">
      <p class="mt-2 text-sm">No invoices yet.</p>
    </div>
  <?php else: ?>
    <div class="bg-white rounded-md border border-gray-200 overflow-hidden">
      <ul class="divide-y divide-gray-100">
        <?php foreach ($invoices as $inv): ?>
          <li>
            <a href="/portal/invoices/<?= (int)$inv['id'] ?>"
               class="flex items-center justify-between px-4 py-4 hover:bg-gray-50">
              <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold truncate"><?= e($inv['invoice_number']) ?></p>
                <p class="text-xs text-gray-400 mt-0.5">
                  Issued: <?= e(date('d M Y', strtotime($inv['issued_at'] ?? 'now'))) ?>
                  · Due: <?= e(date('d M Y', strtotime($inv['due_date'] ?? $inv['issued_at'] ?? 'now'))) ?>
                </p>
              </div>
              <div class="text-end ml-4 flex-shrink-0">
                <p class="text-sm font-bold"><?= format_money((int)$inv['total_minor'], $inv['currency_code']) ?></p>
                <?php if ((int)$inv['paid_minor'] > 0 && (int)$inv['paid_minor'] < (int)$inv['total_minor']): ?>
                  <p class="text-xs text-gray-400">Paid: <?= format_money((int)$inv['paid_minor'], $inv['currency_code']) ?></p>
                <?php endif; ?>
                <span class="badge <?= $statusColors[$inv['status']] ?? 'badge-neutral' ?> text-xs mt-0.5">
                  <?= e(ucfirst(str_replace('_',' ',$inv['status']))) ?>
                </span>
              </div>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <?php if ($last_page > 1): ?>
      <div class="flex justify-center gap-1">
        <?php for ($p = max(1,$page-2); $p <= min($last_page,$page+2); $p++): ?>
          <a href="?page=<?= $p ?>"
             class="w-10 h-10 flex items-center justify-center rounded-lg border text-sm
                    <?= $p===$page ? 'bg-brand-800 text-white border-brand-800' : 'border-gray-300 text-gray-600 hover:bg-gray-50' ?>">
            <?= $p ?>
          </a>
        <?php endfor; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
