<?php
$isOpen = !in_array($ticket['status'], ['resolved','closed'], true);
$statusColors = ['open'=>'badge-warning','in_progress'=>'badge-info','pending_customer'=>'badge-info','resolved'=>'badge-success','closed'=>'badge-neutral'];
?>
<div class="space-y-4">
  <div class="flex items-center gap-3 flex-wrap">
    <a href="/portal/tickets" class="text-gray-500 hover:text-brand-800">← Tickets</a>
    <h1 class="text-xl font-bold text-brand-800 truncate"><?= e($ticket['subject']) ?></h1>
    <span class="badge <?= $statusColors[$ticket['status']] ?? 'badge-neutral' ?>">
      <?= e(ucfirst(str_replace('_', ' ', $ticket['status']))) ?>
    </span>
  </div>
  <p class="text-xs text-gray-400"><?= e($ticket['reference']) ?> · opened <?= e(date('d M Y', strtotime($ticket['opened_at'] ?? $ticket['created_at']))) ?></p>

  <!-- Reply thread -->
  <div class="space-y-3">
    <?php foreach ($replies as $reply): ?>
      <?php $isStaff = empty($reply['customer_id']); ?>
      <div class="flex <?= $isStaff ? '' : 'flex-row-reverse' ?> gap-3 items-end">
        <div class="w-8 h-8 rounded-md flex-shrink-0 flex items-center justify-center text-sm font-bold <?= $isStaff ? 'bg-brand-100 text-brand-800' : 'bg-gray-200 text-gray-700' ?>">
          <?= $isStaff ? mb_substr($reply['author_name'] ?? 'S', 0, 1) : mb_substr($customer['name'], 0, 1) ?>
        </div>
        <div class="max-w-xs sm:max-w-sm lg:max-w-md <?= $isStaff ? '' : 'items-end flex flex-col' ?>">
          <div class="rounded-md px-4 py-3 text-sm <?= $isStaff ? 'bg-white border border-gray-200 rounded-tl-none' : 'bg-brand-800 text-white rounded-tr-none' ?>">
            <?= nl2br(e($reply['body'])) ?>
          </div>
          <p class="text-xs text-gray-400 mt-1 px-1">
            <?= $isStaff ? e($reply['author_name'] ?? 'Support') : 'You' ?>
            · <?= e(date('d M H:i', strtotime($reply['created_at']))) ?>
          </p>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Reply form -->
  <?php if ($isOpen): ?>
    <form method="POST" action="/portal/tickets/<?= (int)$ticket['id'] ?>/reply"
          class="bg-white rounded-md border border-gray-200 p-4 space-y-3" novalidate>
      <?= csrf_field() ?>
      <textarea name="body" rows="3"
                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
                placeholder="Write your reply…" required></textarea>
      <button type="submit"
              class="rounded-lg bg-brand-800 text-white font-semibold px-5 py-2 text-sm hover:bg-brand-700">
        Send Reply
      </button>
    </form>
  <?php else: ?>
    <div class="bg-gray-50 rounded-md border border-gray-200 p-4 text-center text-sm text-gray-500">
      This ticket is <?= e($ticket['status']) ?>. <a href="/portal/tickets" class="text-brand-800 hover:underline"><?= t('common.auto.open_a_new_ticket') ?></a> if you need further help.
    </div>
  <?php endif; ?>
</div>
