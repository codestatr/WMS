<?php /* Admin: Reward catalogue */ ?>
<div class="space-y-4">
  <!-- Sub-nav -->
  <div class="flex items-center gap-4 text-sm flex-wrap">
    <h2 class="text-xl font-bold text-brand-800 me-4">Rewards</h2>
    <?php foreach (['/rewards/rules'=>'Rules','/rewards/catalogue'=>'Catalogue','/rewards/ledger'=>'Ledger','/rewards/redemptions'=>'Redemptions'] as $href=>$lbl): ?>
      <a href="<?= e($href) ?>" class="<?= str_starts_with($_SERVER['REQUEST_URI']??'',$href)?'font-semibold text-brand-800 border-b-2 border-brand-800':'text-muted hover:text-base' ?> pb-1"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>

  <?php if ($gate?->allows('rewards.manage')): ?>
    <div class="card">
      <h3 class="font-semibold text-sm mb-3"><?= t('common.auto.add_catalogue_item') ?></h3>
      <form method="POST" action="/rewards/catalogue" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <div class="col-span-2">
          <label class="form-label text-xs">Name *</label>
          <input type="text" name="name" class="form-input" required maxlength="150" placeholder="e.g. 1-month service discount">
        </div>
        <div>
          <label class="form-label text-xs">Points Cost *</label>
          <input type="number" name="points_cost" min="1" class="form-input" required value="100">
        </div>
        <div>
          <label class="form-label text-xs">Stock (blank = unlimited)</label>
          <input type="number" name="stock" min="0" class="form-input" placeholder="Unlimited">
        </div>
        <div class="col-span-2">
          <label class="form-label text-xs"><?= t('common.auto.description') ?></label>
          <input type="text" name="description" class="form-input" maxlength="300" placeholder="Optional description">
        </div>
        <div class="flex items-end gap-2 col-span-2">
          <label class="flex items-center gap-1 text-sm cursor-pointer">
            <input type="checkbox" name="is_active" value="1" checked> Active
          </label>
          <button type="submit" class="btn-primary text-sm ms-auto">Add Item</button>
        </div>
      </form>
    </div>
  <?php endif; ?>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($items)): ?>
      <div class="p-8 text-center text-muted">No catalogue items yet.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Name</th><th><?= t('common.auto.description') ?></th><th class="text-end"><?= t('common.auto.points_cost') ?></th><th class="text-center">Stock</th><th>Active</th><th><span class="sr-only">Edit</span></th></tr></thead>
        <tbody>
          <?php foreach ($items as $item): ?>
            <tr>
              <td class="font-medium text-sm"><?= e($item['name']) ?></td>
              <td class="text-xs text-muted max-w-xs"><?= e(mb_strimwidth($item['description']??'',0,60,'…')) ?></td>
              <td class="text-end font-bold text-brand-800"><?= number_format((int)$item['points_cost']) ?></td>
              <td class="text-center text-sm"><?= $item['stock'] !== null ? number_format((int)$item['stock']) : '∞' ?></td>
              <td><span class="badge <?= $item['is_active'] ? 'badge-success' : 'badge-neutral' ?> text-xs"><?= $item['is_active'] ? 'Active' : 'Off' ?></span></td>
              <td class="text-end">
                <?php if ($gate?->allows('rewards.manage')): ?>
                  <button type="button" class="text-xs text-link hover:underline"
                          onclick="editItem(<?= htmlspecialchars(json_encode($item),ENT_QUOTES) ?>)">Edit</button>
                  <form method="POST" action="/rewards/catalogue/<?= (int)$item['id'] ?>/delete" class="inline ms-2">
                    <?= csrf_field() ?>
                    <button class="text-xs text-red-600 hover:underline" data-confirm="Deactivate?"><?= t('common.auto.deactivate') ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

<dialog id="edit-item-modal" class="rounded-md shadow-sm p-6 w-full max-w-sm backdrop:bg-black/40">
  <h3 class="font-semibold mb-4"><?= t('common.auto.edit_catalogue_item') ?></h3>
  <form method="POST" id="edit-item-form" class="space-y-3">
    <?= csrf_field() ?>
    <input type="hidden" name="_method" value="PUT">
    <div><label class="form-label">Name</label><input type="text" name="name" class="form-input" required id="ei_name"></div>
    <div><label class="form-label"><?= t('common.auto.description') ?></label><input type="text" name="description" class="form-input" id="ei_desc"></div>
    <div class="grid grid-cols-2 gap-3">
      <div><label class="form-label text-xs"><?= t('common.auto.points_cost') ?></label><input type="number" name="points_cost" min="1" class="form-input" id="ei_cost" required></div>
      <div><label class="form-label text-xs">Stock</label><input type="number" name="stock" min="0" class="form-input" id="ei_stock" placeholder="Unlimited"></div>
    </div>
    <label class="flex items-center gap-2 text-sm cursor-pointer">
      <input type="checkbox" name="is_active" value="1" id="ei_active"> Active
    </label>
    <div class="flex justify-end gap-3 pt-2">
      <button type="button" onclick="document.getElementById('edit-item-modal').close()" class="btn-secondary">Cancel</button>
      <button type="submit" class="btn-primary">Save</button>
    </div>
  </form>
</dialog>
<script>
function editItem(item) {
  const f = document.getElementById('edit-item-form');
  f.action = '/rewards/catalogue/' + item.id;
  document.getElementById('ei_name').value   = item.name;
  document.getElementById('ei_desc').value   = item.description || '';
  document.getElementById('ei_cost').value   = item.points_cost;
  document.getElementById('ei_stock').value  = item.stock !== null ? item.stock : '';
  document.getElementById('ei_active').checked = !!parseInt(item.is_active);
  document.getElementById('edit-item-modal').showModal();
}
</script>
