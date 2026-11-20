<?php /* Admin: Redemptions */ ?>
<?php $statusColors = ['pending'=>'badge-warning','fulfilled'=>'badge-success','cancelled'=>'badge-neutral']; ?>
<div class="space-y-4">
  <!-- Sub-nav -->
  <div class="flex items-center gap-4 text-sm flex-wrap">
    <h2 class="text-xl font-bold text-brand-800 me-4">Rewards</h2>
    <?php foreach (['/rewards/rules'=>'Rules','/rewards/catalogue'=>'Catalogue','/rewards/ledger'=>'Ledger','/rewards/redemptions'=>'Redemptions'] as $href=>$lbl): ?>
      <a href="<?= e($href) ?>" class="<?= str_starts_with($_SERVER['REQUEST_URI']??'',$href)?'font-semibold text-brand-800 border-b-2 border-brand-800':'text-muted hover:text-base' ?> pb-1"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label class="form-label">Status</label>
      <select name="status" class="form-input">
        <option value="">All</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label"><?= t('common.auto.customer_id') ?></label>
      <input type="number" name="customer_id" value="<?= e($filters['customer_id']??'') ?>" class="form-input w-28" placeholder="All">
    </div>
    <button type="submit" class="btn-primary">Filter</button>
    <?php if (array_filter($filters)): ?><a href="/rewards/redemptions" class="btn-secondary">Clear</a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted">No redemptions found.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Date</th><th>Customer</th><th>Item</th><th class="text-end">Points</th><th>Code</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
          <?php foreach ($result['data'] as $r): ?>
            <tr>
              <td class="text-xs text-muted"><?= e(substr($r['created_at'],0,10)) ?></td>
              <td class="text-sm"><?= e($r['customer_name'] ?? '#'.$r['customer_id']) ?></td>
              <td class="text-sm"><?= e($r['item_name'] ?? '-') ?></td>
              <td class="text-end font-bold text-brand-800"><?= number_format((int)$r['points_spent']) ?></td>
              <td class="font-mono text-xs"><?= e($r['redemption_code'] ?? '') ?></td>
              <td><span class="badge <?= $statusColors[$r['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst($r['status'])) ?></span></td>
              <td class="text-end">
                <?php if ($r['status']==='pending' && $gate?->allows('rewards.fulfil')): ?>
                  <button type="button" class="text-xs text-green-700 hover:underline me-2"
                          onclick="fulfil(<?= (int)$r['id'] ?>)">Fulfil</button>
                  <form method="POST" action="/rewards/redemptions/<?= (int)$r['id'] ?>/cancel" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="reason" value="Admin cancelled">
                    <button class="text-xs text-red-600 hover:underline"
                            data-confirm="Cancel and refund points?">Cancel</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php if ($result['last_page'] > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span>Page <?= $result['page'] ?> of <?= $result['last_page'] ?></span>
          <div class="flex gap-1">
            <?php for ($p=max(1,$result['page']-2); $p<=min($result['last_page'],$result['page']+2); $p++): ?>
              <a href="?page=<?= $p ?>" class="px-3 py-1 rounded border <?= $p===$result['page']?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<!-- Fulfil modal -->
<dialog id="fulfil-modal" class="rounded-md shadow-sm p-6 w-full max-w-sm backdrop:bg-black/40">
  <h3 class="font-semibold mb-4"><?= t('common.auto.fulfil_redemption') ?></h3>
  <form method="POST" id="fulfil-form" class="space-y-3">
    <?= csrf_field() ?>
    <div>
      <label class="form-label"><?= t('common.auto.fulfilment_note') ?></label>
      <input type="text" name="note" class="form-input" placeholder="e.g. Discount applied to invoice reference">
    </div>
    <div class="flex justify-end gap-3">
      <button type="button" onclick="document.getElementById('fulfil-modal').close()" class="btn-secondary">Cancel</button>
      <button type="submit" class="btn-primary"><?= t('common.auto.confirm_fulfilled') ?></button>
    </div>
  </form>
</dialog>
<script>
function fulfil(id) {
  document.getElementById('fulfil-form').action = '/rewards/redemptions/' + id + '/fulfil';
  document.getElementById('fulfil-modal').showModal();
}
</script>
