<?php
$sc = ['open'=>'badge-warning','in_progress'=>'badge-info','pending_customer'=>'badge-warning','resolved'=>'badge-success','closed'=>'badge-neutral'];
$pc = ['urgent'=>'badge-danger','high'=>'badge-warning','medium'=>'badge-info','low'=>'badge-neutral'];
$canManage = $gate?->allows('tickets.manage');
$isOpen    = !in_array($ticket['status'],['resolved','closed']);
$slaLeft   = (int)($ticket['sla_minutes_left'] ?? 0);
$slaBreach = $slaLeft < 0 && $isOpen;
?>
<div class="max-w-3xl space-y-6">

  <!-- Header -->
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div>
      <nav class="text-sm text-muted mb-1"><a href="/tickets" class="hover:text-primary">Support</a> / <span><?= e($ticket['reference']) ?></span></nav>
      <h2 class="text-xl font-bold text-brand-800"><?= e($ticket['subject']) ?></h2>
      <div class="flex flex-wrap gap-2 mt-1">
        <span class="badge <?= $sc[$ticket['status']]??'badge-neutral' ?>"><?= e(ucwords(str_replace('_',' ',$ticket['status']))) ?></span>
        <span class="badge <?= $pc[$ticket['priority']]??'badge-neutral' ?>"><?= e(ucfirst($ticket['priority'])) ?></span>
        <?php if ($slaBreach): ?>
          <span class="badge badge-danger"><?= ui_icon('alert') ?> <?= t('common.auto.sla_breached') ?></span>
        <?php elseif ($isOpen && $slaLeft > 0): ?>
          <span class="badge badge-neutral"><?= ui_icon('clock') ?> <?= round($slaLeft/60,1) ?>h left</span>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($canManage && $isOpen): ?>
      <div class="flex gap-2 flex-wrap">
        <form method="POST" action="/tickets/<?= (int)$ticket['id'] ?>/resolve" class="inline">
          <?= csrf_field() ?><button type="submit" class="btn-primary text-sm"><?= ui_icon('check') ?> Resolve</button>
        </form>
      </div>
    <?php endif; ?>
  </div>

  <!-- Meta -->
  <div class="card">
    <dl class="grid grid-cols-2 sm:grid-cols-3 gap-x-8 gap-y-3 text-sm">
      <?php foreach ([
        ['Customer',   e($ticket['customer_name']??'Internal')],
        ['Category',   ucfirst($ticket['category']??'')],
        ['Origin',     ucfirst($ticket['origin']??'web')],
        ['Assignee',   e($ticket['assignee_name']??'Unassigned')],
        ['SLA Deadline', substr($ticket['sla_deadline']??'-',0,16)],
        ['Created',    substr($ticket['created_at'],0,10)],
      ] as [$l,$v]):?>
        <div><dt class="text-muted"><?= $l ?></dt><dd class="font-medium"><?= $v ?></dd></div>
      <?php endforeach; ?>
    </dl>
  </div>

  <!-- Thread -->
  <div class="space-y-3">
    <?php foreach ($replies as $r): ?>
      <?php $isInternal = (bool)$r['is_internal']; $isAgent = !empty($r['user_id']); ?>
      <div class="card <?= $isInternal ? 'bg-amber-50 border-amber-200' : ($isAgent ? 'border-brand-300' : '') ?>">
        <div class="flex items-center gap-2 mb-2 text-xs text-muted">
          <span class="font-medium text-sm"><?= e($r['user_name'] ?? $r['customer_name'] ?? 'System') ?></span>
          <?php if ($isInternal): ?><span class="badge badge-warning text-xs"><?= t('common.auto.internal_note') ?></span><?php endif; ?>
          <span class="ms-auto"><?= e(substr($r['created_at'],0,16)) ?></span>
        </div>
        <p class="text-sm whitespace-pre-wrap"><?= e($r['body']) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Reply form -->
  <?php if ($canManage && $isOpen): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold border-b border-surface pb-2">Reply</h3>
      <form method="POST" action="/tickets/<?= (int)$ticket['id'] ?>/reply" novalidate>
        <?= csrf_field() ?>
        <textarea name="body" rows="4" class="form-input" required placeholder="Type your reply…"></textarea>
        <div class="flex items-center justify-between mt-2 flex-wrap gap-2">
          <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input type="checkbox" name="is_internal" value="1" class="h-4 w-4">
            Internal note (not visible to customer)
          </label>
          <button type="submit" class="btn-primary text-sm"><?= t('common.auto.send_reply') ?></button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <!-- Assign -->
  <?php if ($canManage): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold border-b border-surface pb-2">Assign / Update</h3>
      <form method="POST" action="/tickets/<?= (int)$ticket['id'] ?>/assign" class="flex gap-3 items-end flex-wrap">
        <?= csrf_field() ?>
        <div class="flex-1">
          <label for="assigned_to" class="form-label text-xs">Assign to (User ID)</label>
          <input type="number" id="assigned_to" name="assigned_to" value="<?= e($ticket['assigned_to']??'') ?>" class="form-input w-32">
        </div>
        <button type="submit" class="btn-primary text-sm"><?= te('action.assign') ?></button>
      </form>
    </div>
  <?php endif; ?>

  <!-- Close with satisfaction rating -->
  <?php if ($canManage && $ticket['status'] === 'resolved'): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold"><?= t('common.auto.close_ticket') ?></h3>
      <form method="POST" action="/tickets/<?= (int)$ticket['id'] ?>/close" class="flex gap-3 items-end flex-wrap">
        <?= csrf_field() ?>
        <div>
          <label class="form-label text-xs">Customer Satisfaction (1–5)</label>
          <select name="satisfaction" class="form-input">
            <option value=""><?= t('common.auto.not_rated') ?></option>
            <?php for($i=1;$i<=5;$i++): ?>
              <option value="<?= $i ?>"><?= $i ?> star<?= $i === 1 ? '' : 's' ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <button type="submit" class="btn-secondary text-sm" data-confirm="Close this ticket?"><?= ui_icon('close') ?> <?= t('common.auto.close_ticket') ?></button>
      </form>
    </div>
  <?php endif; ?>

</div>
