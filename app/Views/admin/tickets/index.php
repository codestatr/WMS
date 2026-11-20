<?php
$sc = ['open'=>'badge-warning','in_progress'=>'badge-info','pending_customer'=>'badge-warning',
       'resolved'=>'badge-success','closed'=>'badge-neutral'];
$si = ['open'=>'clipboard','in_progress'=>'play','pending_customer'=>'clock','resolved'=>'check','closed'=>'close'];
$pc = ['urgent'=>'badge-danger','high'=>'badge-warning','medium'=>'badge-info','low'=>'badge-neutral'];
$pi = ['urgent'=>'alert','high'=>'alert','medium'=>'alert','low'=>'info'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.support') ?></h2>
    <?php if ($gate?->allows('tickets.manage')): ?>
      <a href="/tickets/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
    <?php endif; ?>
  </div>

  <?php if ($breaches > 0): ?>
    <div class="panel-tint border-red-400 text-red-800 text-sm">
      <?= ui_icon('alert') ?> <strong><?= $breaches ?></strong> ticket(s) have breached SLA.
      <a href="?status=open" class="underline ms-2"><?= t('common.auto.view_open_tickets') ?></a>
    </div>
  <?php endif; ?>

  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-40">
      <label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($filters['q']??'') ?>" class="form-input" placeholder="Reference, subject, customer…">
    </div>
    <div>
      <label for="status" class="form-label">Status</label>
      <select id="status" name="status" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucwords(str_replace('_',' ',$s))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="priority" class="form-label">Priority</label>
      <select id="priority" name="priority" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($priorities as $p): ?>
          <option value="<?= e($p) ?>" <?= ($filters['priority']??'')===$p?'selected':'' ?>><?= e(ucfirst($p)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if (array_filter($filters)): ?><a href="/tickets" class="btn-secondary"><?= te('action.cancel') ?></a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('ticket', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr>
          <th><?= t('common.auto.reference') ?></th><th>Subject</th><th>Customer</th>
          <th>Priority</th><th>Assignee</th><th>SLA</th><th>Status</th>
          <th><span class="sr-only">Actions</span></th>
        </tr></thead>
        <tbody>
          <?php foreach ($result['data'] as $t): ?>
            <?php
            $slaLeft = (int)($t['sla_minutes_left'] ?? 0);
            $slaBreach = $slaLeft < 0 && !in_array($t['status'],['resolved','closed']);
            $slaBadge  = $slaBreach ? 'badge-danger' : ($slaLeft < 120 ? 'badge-warning' : 'badge-neutral');
            $slaText   = $slaBreach
                ? 'Breached'
                : ($slaLeft > 0 ? round($slaLeft/60,1).'h left' : '-');
            ?>
            <tr>
              <td class="font-mono text-sm font-medium">
                <a href="/tickets/<?= (int)$t['id'] ?>" class="text-link hover:underline"><?= e($t['reference']) ?></a>
              </td>
              <td class="text-sm max-w-xs truncate"><?= e($t['subject']) ?></td>
              <td class="text-sm"><?= e($t['customer_name']??'Internal') ?></td>
              <td>
                <span class="badge <?= $pc[$t['priority']]??'badge-neutral' ?>">
                  <?= ui_icon($pi[$t['priority']] ?? 'info') ?>
                  <?= e(ucfirst($t['priority'])) ?>
                </span>
              </td>
              <td class="text-sm"><?= e($t['assignee_name']??'Unassigned') ?></td>
              <td>
                <?php if (!in_array($t['status'],['resolved','closed'])): ?>
                  <span class="badge <?= $slaBadge ?> text-xs">
                    <?= ui_icon($slaBreach ? 'alert' : 'clock') ?>
                    <?= e($slaText) ?>
                  </span>
                <?php else: ?><span class="text-muted text-xs">-</span><?php endif; ?>
              </td>
              <td>
                <span class="badge <?= $sc[$t['status']]??'badge-neutral' ?>">
                  <?= ui_icon($si[$t['status']] ?? 'circle') ?>
                  <?= e(ucwords(str_replace('_',' ',$t['status']))) ?>
                </span>
              </td>
              <td class="text-end">
                <a href="/tickets/<?= (int)$t['id'] ?>" class="text-sm text-link hover:underline"><?= te('action.view') ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php if ($result['last_page']>1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span><?= te('pagination.showing',[':from'=>($result['page']-1)*$result['per_page']+1,':to'=>min($result['page']*$result['per_page'],$result['total']),':total'=>$result['total']]) ?></span>
          <div class="flex gap-1">
            <?php for($p=max(1,$result['page']-2);$p<=min($result['last_page'],$result['page']+2);$p++): ?>
              <a href="?page=<?= $p ?>&status=<?= urlencode($filters['status']??'') ?>&priority=<?= urlencode($filters['priority']??'') ?>"
                 class="px-3 py-1 rounded border <?= $p===$result['page']?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
