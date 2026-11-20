<?php $statusColors=['active'=>'badge-success','inactive'=>'badge-neutral','closed'=>'badge-danger']; ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('aggregation.title') ?></h2>
    <div class="flex gap-2">
      <?php if ($gate?->allows('aggregation.manage')): ?>
        <a href="/aggregation/create" class="btn-primary">+ <?= te('aggregation.add_centre') ?></a>
      <?php endif; ?>
      <a href="/aggregation/buybacks" class="btn-secondary"><?= te('aggregation.all_buybacks') ?></a>
    </div>
  </div>
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div><label class="form-label"><?= te('action.search') ?></label><input type="search" name="search" value="<?= e($filters['search']??'') ?>" class="form-input" placeholder="<?= te('aggregation.name_placeholder') ?>"></div>
    <div><label class="form-label"><?= te('common.status') ?></label>
      <select name="status" class="form-input">
        <option value=""><?= te('aggregation.all') ?></option>
        <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
      </select></div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
  </form>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-10 text-center text-muted"><?= ui_icon('building', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('aggregation.none') ?></p>
        <?php if ($gate?->allows('aggregation.manage')): ?><a href="/aggregation/create" class="btn-primary mt-4 inline-block"><?= te('aggregation.add_first_centre') ?></a><?php endif; ?>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th><?= te('common.name') ?></th><th><?= te('common.location') ?></th><th class="text-end"><?= te('aggregation.stock_kg') ?></th><th class="text-end"><?= te('aggregation.transactions') ?></th><th><?= te('common.status') ?></th><th><span class="sr-only"><?= te('action.view') ?></span></th></tr></thead>
        <tbody>
          <?php foreach ($result['data'] as $c): ?>
            <tr>
              <td class="font-medium"><a href="/aggregation/<?= (int)$c['id'] ?>" class="text-link hover:underline"><?= e($c['name']) ?></a></td>
              <td class="text-sm text-muted"><?= e($c['location_name']??'-') ?></td>
              <td class="text-end text-sm"><?= number_format((float)$c['total_stock_kg'],1) ?></td>
              <td class="text-end text-sm"><?= number_format((int)$c['transaction_count']) ?></td>
              <td><span class="badge <?= $statusColors[$c['status']]??'badge-neutral' ?> text-xs"><?= e(ucfirst($c['status'])) ?></span></td>
              <td class="text-end"><a href="/aggregation/<?= (int)$c['id'] ?>" class="text-sm text-link hover:underline"><?= te('action.view') ?></a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
