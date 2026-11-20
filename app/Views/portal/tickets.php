<?php
$statusColors = ['open'=>'badge-warning','in_progress'=>'badge-info','pending_customer'=>'badge-info','resolved'=>'badge-success','closed'=>'badge-neutral'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-3">
    <h1 class="text-xl font-bold text-brand-800"><?= t('common.auto.support_tickets') ?></h1>
    <button type="button" onclick="document.getElementById('new-ticket').classList.toggle('hidden')"
            class="text-sm bg-brand-800 text-white rounded-lg px-4 py-2 hover:bg-brand-700">
      + New Ticket
    </button>
  </div>

  <!-- New ticket form -->
  <div id="new-ticket" class="hidden bg-white rounded-md border border-gray-200 p-5 space-y-3">
    <h2 class="font-semibold text-sm"><?= t('common.auto.open_new_ticket') ?></h2>
    <form method="POST" action="/portal/tickets" class="space-y-3" novalidate>
      <?= csrf_field() ?>
      <div>
        <label class="block text-xs text-gray-500 mb-1">Subject *</label>
        <input type="text" name="subject" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800" required maxlength="200" placeholder="Brief description of your issue">
      </div>
      <div>
        <label class="block text-xs text-gray-500 mb-1">Category</label>
        <select name="category" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800">
          <?php foreach (['general'=>'General','billing'=>'Billing','collection'=>'Missed Collection','technical'=>'Technical'] as $v=>$l): ?>
            <option value="<?= e($v) ?>"><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs text-gray-500 mb-1">Description *</label>
        <textarea name="body" rows="3" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800" required placeholder="Describe your issue in detail…"></textarea>
      </div>
      <button type="submit" class="w-full rounded-lg bg-brand-800 text-white font-semibold py-2.5 text-sm hover:bg-brand-700">
        Submit Ticket
      </button>
    </form>
  </div>

  <!-- Filter tabs -->
  <div class="flex gap-2 text-sm">
    <?php foreach (['open'=>'Open','closed'=>'Closed',''=>'All'] as $val=>$lbl): ?>
      <a href="/portal/tickets<?= $val ? '?filter='.$val : '' ?>"
         class="px-3 py-1 rounded-sm border <?= $filter===$val ? 'bg-brand-800 text-white border-brand-800' : 'border-gray-300 text-gray-600 hover:bg-gray-50' ?>">
        <?= $lbl ?>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Ticket list -->
  <?php if (empty($tickets)): ?>
    <div class="bg-white rounded-md border border-gray-200 p-10 text-center text-gray-400">
      <p class="mt-2 text-sm">No tickets found.</p>
    </div>
  <?php else: ?>
    <div class="bg-white rounded-md border border-gray-200 divide-y divide-gray-100">
      <?php foreach ($tickets as $t): ?>
        <a href="/portal/tickets/<?= (int)$t['id'] ?>"
           class="flex items-center justify-between px-4 py-4 hover:bg-gray-50">
          <div class="flex-1 min-w-0">
            <p class="text-sm font-medium truncate"><?= e($t['subject']) ?></p>
            <p class="text-xs text-gray-400 mt-0.5"><?= e($t['reference']) ?> · <?= e(date('d M Y', strtotime($t['created_at']))) ?></p>
          </div>
          <span class="badge <?= $statusColors[$t['status']] ?? 'badge-neutral' ?> text-xs flex-shrink-0 ml-3">
            <?= e(ucfirst(str_replace('_', ' ', $t['status']))) ?>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
