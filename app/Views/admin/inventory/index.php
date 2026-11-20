<?php
$canManage=$gate?->allows('inventory.manage')??false;
?>
<div class="space-y-5">
  <div class="flex flex-wrap items-end justify-between gap-3"><div><p class="dashboard-eyebrow"><?= te('inventory.operations') ?></p><h2 class="text-xl font-bold text-brand-800"><?= te('inventory.title') ?></h2><p class="text-sm text-muted mt-1"><?= te('inventory.description') ?></p></div></div>
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <?php foreach([['inventory.items',(int)($summary['items']??0)],['inventory.total_units',(int)($summary['total_units']??0)],['inventory.assigned',(int)($summary['assigned_units']??0)],['inventory.low_stock',(int)($summary['low_stock']??0)]] as [$label,$value]): ?>
      <div class="card"><p class="text-sm text-muted"><?= te($label) ?></p><p class="text-2xl font-bold mt-1 <?= $label==='inventory.low_stock'&&$value?'text-red-600':'text-brand-800' ?>"><?= number_format($value) ?></p></div>
    <?php endforeach; ?>
  </div>
  <?php if($canManage): ?>
  <form method="POST" action="/inventory" class="card space-y-3">
    <?= csrf_field() ?><h3 class="font-semibold"><?= te('inventory.add_stock') ?></h3>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
      <div><label class="form-label"><?= te('inventory.item_name') ?> *</label><input class="form-input" name="item_name" maxlength="150" required></div>
      <div><label class="form-label"><?= te('inventory.category') ?> *</label><input class="form-input" name="category" maxlength="80" placeholder="<?= te('inventory.category_placeholder') ?>" required></div>
      <div><label class="form-label"><?= te('inventory.asset_tag') ?></label><input class="form-input" name="asset_tag" maxlength="80"></div>
      <div><label class="form-label"><?= te('inventory.condition') ?></label><select class="form-input" name="condition_status"><option value="good"><?= te('inventory.good') ?></option><option value="fair"><?= te('inventory.fair') ?></option><option value="needs_repair"><?= te('inventory.needs_repair') ?></option><option value="damaged"><?= te('inventory.damaged') ?></option></select></div>
      <div><label class="form-label"><?= te('inventory.quantity_in_stock') ?></label><input class="form-input" type="number" name="quantity_total" min="0" value="1" required></div>
      <div><label class="form-label">Reorder when available ≤</label><input class="form-input" type="number" name="reorder_level" min="0" value="0"></div>
      <div><label class="form-label"><?= te('inventory.storage_location') ?></label><input class="form-input" name="storage_location" maxlength="150"></div>
      <div><label class="form-label"><?= te('inventory.notes') ?></label><input class="form-input" name="notes" maxlength="2000"></div>
    </div>
    <button class="btn-primary text-sm" type="submit"><?= te('inventory.add_item') ?></button>
  </form>
  <?php endif; ?>
  <div class="card p-0 overflow-x-auto"><table class="table-brand w-full"><thead><tr><th><?= te('inventory.item') ?></th><th><?= te('inventory.category_tag') ?></th><th><?= te('inventory.condition') ?></th><th><?= te('inventory.location') ?></th><th><?= te('inventory.total') ?></th><th><?= te('inventory.assigned') ?></th><th><?= te('inventory.available') ?></th><?php if($canManage): ?><th><?= te('inventory.record_movement') ?></th><?php endif; ?></tr></thead><tbody>
  <?php if(!$items): ?><tr><td colspan="<?= $canManage?8:7 ?>" class="p-8 text-center text-muted"><?= te('inventory.empty') ?></td></tr><?php endif; ?>
  <?php foreach($items as $item): $available=(int)$item['quantity_total']-(int)$item['quantity_assigned']; $low=$available<=(int)$item['reorder_level']; ?>
    <tr><td class="font-medium"><?= e($item['item_name']) ?></td><td><?= e($item['category']) ?><?= $item['asset_tag']?' · '.e($item['asset_tag']):'' ?></td><td><?= e(ucwords(str_replace('_',' ',$item['condition_status']))) ?></td><td><?= e($item['storage_location']?:'—') ?></td><td><?= (int)$item['quantity_total'] ?></td><td><?= (int)$item['quantity_assigned'] ?></td><td class="<?= $low?'font-semibold text-red-600':'' ?>"><?= $available ?><?= $low?' · Reorder':'' ?></td>
    <?php if($canManage): ?><td><form method="POST" action="/inventory/<?= (int)$item['id'] ?>/movement" class="flex flex-wrap items-end gap-2 min-w-72"><?= csrf_field() ?><select name="action" class="form-input text-xs"><option value="issued"><?= te('inventory.issue') ?></option><option value="returned"><?= te('inventory.return') ?></option><option value="received"><?= te('inventory.receive') ?></option><option value="adjusted"><?= te('inventory.write_off') ?></option></select><input name="quantity" type="number" min="1" value="1" required class="form-input w-20 text-xs"><input name="assigned_to" maxlength="150" placeholder="<?= te('inventory.staff_for_issue') ?>" class="form-input w-36 text-xs"><button class="btn-secondary text-xs" type="submit"><?= te('inventory.save') ?></button></form></td><?php endif; ?></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <section class="card space-y-3"><h3 class="font-semibold"><?= te('inventory.recent_activity') ?></h3><?php if(!$events): ?><p class="text-sm text-muted"><?= te('inventory.activity_empty') ?></p><?php else: ?><div class="overflow-x-auto"><table class="table-brand w-full"><thead><tr><th><?= te('inventory.date') ?></th><th><?= te('inventory.item') ?></th><th><?= te('inventory.action') ?></th><th><?= te('inventory.quantity') ?></th><th><?= te('inventory.assigned_to') ?></th><th><?= te('inventory.recorded_by') ?></th><th><?= te('inventory.notes') ?></th></tr></thead><tbody><?php foreach($events as $event): ?><tr><td><?= e(substr($event['created_at'],0,16)) ?></td><td><?= e($event['item_name']) ?></td><td><?= e(ucfirst($event['action'])) ?></td><td><?= (int)$event['quantity'] ?></td><td><?= e($event['assigned_to']?:'—') ?></td><td><?= e($event['actor_name']?:te('inventory.system')) ?></td><td><?= e($event['notes']?:'—') ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
</div>
