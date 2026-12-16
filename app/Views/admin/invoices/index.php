<?php
$sc = ['draft'=>'badge-neutral','sent'=>'badge-info','partially_paid'=>'badge-warning',
       'paid'=>'badge-success','overdue'=>'badge-danger','void'=>'badge-neutral'];
$si = ['draft'=>'file','sent'=>'file','partially_paid'=>'clock','paid'=>'check','overdue'=>'alert','void'=>'close'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.invoices') ?></h2>
    <div class="flex gap-2">
      <?php if ($gate?->allows('invoices.view')): ?>
        <a href="/quotations" class="btn-secondary text-sm">Quotations</a>
      <?php endif; ?>
      <a href="/invoices/unallocated" class="btn-secondary text-sm"><?= ui_icon('alert') ?> <?= t('common.auto.unallocated') ?></a>
      <?php if ($gate?->allows('invoices.create')): ?>
        <a href="/invoices/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($overdueCount > 0): ?>
    <div class="panel-tint border-red-400 text-red-800 text-sm">
      <?= ui_icon('alert') ?> <strong><?= $overdueCount ?></strong> invoice(s) are overdue.
      <a href="?status=overdue" class="underline ms-2"><?= t('common.auto.view_overdue') ?></a>
    </div>
  <?php endif; ?>

  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-40">
      <label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($filters['q']??'') ?>" class="form-input" placeholder="Invoice no., customer…">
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
      <label for="from" class="form-label">From</label>
      <input type="date" id="from" name="from" value="<?= e($filters['from']??'') ?>" class="form-input">
    </div>
    <div>
      <label for="to" class="form-label">To</label>
      <input type="date" id="to" name="to" value="<?= e($filters['to']??'') ?>" class="form-input">
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if (array_filter($filters)): ?><a href="/invoices" class="btn-secondary"><?= te('action.cancel') ?></a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('file', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Invoice #</th><th>Customer</th><th>Total</th><th>Paid</th><th>Due Date</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($result['data'] as $inv): ?>
            <?php
            $total = (int)$inv['total_minor'];
            $paid  = (int)$inv['paid_minor'];
            $pct   = $total > 0 ? min(100, (int)round($paid/$total*100)) : 0;
            $past  = $inv['due_date'] && $inv['due_date'] < date('Y-m-d') && $inv['status'] !== 'paid';
            ?>
            <tr>
              <td class="font-mono font-medium">
                <a href="/invoices/<?= (int)$inv['id'] ?>" class="text-link hover:underline"><?= e($inv['invoice_number']) ?></a>
              </td>
              <td class="text-sm"><?= e($inv['customer_name']) ?></td>
              <td class="font-mono text-sm"><?= format_money($total, $currency) ?></td>
              <td>
                <div class="flex items-center gap-2">
                  <div class="w-16 bg-gray-200 rounded-sm h-1.5" aria-hidden="true">
                    <div class="h-1.5 rounded-sm bg-brand-600" style="width:<?= $pct ?>%"></div>
                  </div>
                  <span class="text-xs font-mono"><?= format_money($paid, $currency) ?></span>
                </div>
              </td>
              <td class="text-sm <?= $past ? 'text-red-600 font-semibold' : '' ?>"><?= e(substr($inv['due_date']??'-',0,10)) ?><?= $past ? ui_icon('alert') : '' ?></td>
              <td>
                <span class="badge <?= $sc[$inv['status']]??'badge-neutral' ?>">
                  <?= ui_icon($si[$inv['status']] ?? 'circle') ?>
                  <?= e(ucwords(str_replace('_',' ',$inv['status']))) ?>
                </span>
              </td>
              <td class="text-end whitespace-nowrap">
                <a href="/invoices/<?= (int)$inv['id'] ?>" class="text-sm text-link hover:underline"><?= te('action.view') ?></a>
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
              <a href="?page=<?= $p ?>&status=<?= urlencode($filters['status']??'') ?>"
                 class="px-3 py-1 rounded border <?= $p===$result['page']?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
