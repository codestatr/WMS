<?php $statusColors=['in_transit'=>'badge-warning','received'=>'badge-info','disposed'=>'badge-success']; ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.chain_of_custody') ?></h2>
    <?php if ($gate?->allows('custody.manage')): ?>
      <a href="/custody/create" class="btn-primary">+ New Record</a>
    <?php endif; ?>
  </div>
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div><label class="form-label"><?= t('common.auto.manifest_ref') ?></label><input type="text" name="manifest" value="<?= e($filters['manifest']??'') ?>" class="form-input" placeholder="MAN-…"></div>
    <div><label class="form-label">Status</label>
      <select name="status" class="form-input">
        <option value="">All</option>
        <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst(str_replace('_',' ',$s))) ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="form-label">From</label><input type="date" name="from" value="<?= e($filters['from']??'') ?>" class="form-input"></div>
    <div><label class="form-label">To</label><input type="date" name="to" value="<?= e($filters['to']??'') ?>" class="form-input"></div>
    <button type="submit" class="btn-primary">Filter</button>
  </form>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-10 text-center text-muted"><?= ui_icon('clipboard', 'ui-icon text-4xl') ?><p class="mt-2">No custody records.</p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Manifest</th><th>Category</th><th class="text-end">Weight</th><th>From → To</th><th>Status</th><th>Date</th><th><span class="sr-only">View</span></th></tr></thead>
        <tbody>
          <?php foreach ($result['data'] as $r): ?>
            <tr>
              <td class="font-mono text-sm"><a href="/custody/chain/<?= urlencode($r['manifest_reference']) ?>" class="text-link hover:underline"><?= e($r['manifest_reference']) ?></a></td>
              <td class="text-sm"><?= e($r['category_name']??'-') ?></td>
              <td class="text-end text-sm"><?= number_format((float)$r['weight_kg'],1) ?> <?= e($r['unit']??'kg') ?></td>
              <td class="text-xs text-muted"><?= e($r['from_name']??'-') ?> → <?= e($r['to_name']??'-') ?></td>
              <td><span class="badge <?= $statusColors[$r['status']]??'badge-neutral' ?> text-xs"><?= e(ucfirst(str_replace('_',' ',$r['status']))) ?></span></td>
              <td class="text-xs text-muted"><?= e(substr($r['transferred_at'],0,10)) ?></td>
              <td class="text-end"><a href="/custody/chain/<?= urlencode($r['manifest_reference']) ?>" class="text-sm text-link hover:underline">Chain</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
