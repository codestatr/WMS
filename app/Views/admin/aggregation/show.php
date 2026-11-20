<?php /* Aggregation Centre detail */ ?>
<div class="space-y-5">
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div>
      <div class="flex items-center gap-3"><a href="/aggregation" class="text-muted hover:text-base">← Centres</a></div>
      <h2 class="text-xl font-bold text-brand-800 mt-1"><?= e($centre['name']) ?></h2>
      <p class="text-sm text-muted"><?= e($centre['location_name']??'') ?></p>
    </div>
    <?php if ($gate?->allows('aggregation.manage')): ?>
      <a href="/aggregation/<?= (int)$centre['id'] ?>/edit" class="btn-secondary text-sm"><?= te('action.edit') ?></a>
    <?php endif; ?>
  </div>

  <!-- Stats -->
  <div class="grid grid-cols-3 gap-3">
    <div class="card text-center"><p class="text-xl font-bold text-brand-800"><?= number_format((int)($stats['transaction_count']??0)) ?></p><p class="text-xs text-muted"><?= te('aggregation.transactions') ?></p></div>
    <div class="card text-center"><p class="text-xl font-bold text-brand-800"><?= number_format((float)($stats['total_kg']??0),1) ?></p><p class="text-xs text-muted"><?= te('aggregation.total_kg') ?></p></div>
    <div class="card text-center"><p class="text-xl font-bold text-brand-800"><?= format_money((int)($stats['total_paid_minor']??0),$currency) ?></p><p class="text-xs text-muted"><?= te('aggregation.total_paid') ?></p></div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <!-- Current stock -->
    <div class="card">
      <h3 class="font-semibold text-sm mb-3"><?= te('aggregation.current_stock') ?></h3>
      <?php if (empty($stock)): ?><p class="text-sm text-muted"><?= te('aggregation.no_stock') ?></p><?php else: ?>
        <table class="table-brand">
          <thead><tr><th><?= te('aggregation.category') ?></th><th class="text-end"><?= te('aggregation.quantity_kg') ?></th></tr></thead>
          <tbody>
            <?php foreach ($stock as $s): ?>
              <tr>
                <td class="text-sm flex items-center gap-2">
                  <?php if ($s['color_hex']): ?><span class="w-3 h-3 rounded-sm inline-block" style="background:<?= e($s['color_hex']) ?>"></span><?php endif; ?>
                  <?= e($s['category_name']??'?') ?>
                </td>
                <td class="text-end font-medium"><?= number_format((float)$s['quantity_kg'],1) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <!-- Price list -->
    <div class="card">
      <h3 class="font-semibold text-sm mb-3"><?= te('aggregation.current_prices') ?> (<?= e($currency) ?>/kg)</h3>
      <?php if ($gate?->allows('aggregation.manage')): ?>
        <form method="POST" action="/aggregation/<?= (int)$centre['id'] ?>/prices" class="grid grid-cols-3 gap-2 mb-3 items-end">
          <?= csrf_field() ?>
          <div><label class="form-label text-xs"><?= te('aggregation.category') ?></label>
            <select name="waste_category_id" class="form-input text-sm">
              <?php foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option><?php endforeach; ?>
            </select></div>
          <div><label class="form-label text-xs"><?= te('aggregation.price_minor_kg') ?></label><input type="number" name="price_minor_per_kg" class="form-input text-sm" required min="1"></div>
          <div class="flex items-end"><button type="submit" class="btn-primary text-sm w-full"><?= te('action.save') ?></button></div>
        </form>
      <?php endif; ?>
      <?php if (empty($prices)): ?><p class="text-sm text-muted"><?= te('aggregation.no_prices') ?></p><?php else: ?>
        <ul class="divide-y divide-surface">
          <?php foreach ($prices as $p): ?>
            <li class="py-2 flex justify-between text-sm">
              <span><?= e($p['category_name']??'?') ?></span>
              <span class="font-medium"><?= format_money((int)$p['price_minor_per_kg'],$currency) ?>/kg</span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <!-- Record buyback -->
  <?php if ($gate?->allows('aggregation.manage')): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold text-sm"><?= te('aggregation.record_buyback') ?></h3>
      <form method="POST" action="/aggregation/<?= (int)$centre['id'] ?>/buybacks" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
        <?= csrf_field() ?>
        <div><label class="form-label text-xs"><?= te('aggregation.category') ?></label>
          <select name="waste_category_id" class="form-input text-sm">
            <?php foreach ($categories as $cat): ?><option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option><?php endforeach; ?>
          </select></div>
        <div><label class="form-label text-xs"><?= te('aggregation.weight_kg') ?></label><input type="number" name="weight_kg" step="0.1" min="0.1" class="form-input" required></div>
        <div><label class="form-label text-xs"><?= te('aggregation.seller_name') ?></label><input type="text" name="seller_name" class="form-input text-sm" placeholder="<?= te('common.optional') ?>"></div>
        <div><label class="form-label text-xs"><?= te('aggregation.payment') ?></label>
          <select name="payment_method" class="form-input text-sm">
          <option value="cash"><?= te('aggregation.cash') ?></option><option value="mobile_money"><?= te('aggregation.mobile_money') ?></option>
          </select></div>
        <div class="col-span-2 md:col-span-4 flex justify-end"><button type="submit" class="btn-primary text-sm"><?= te('aggregation.record') ?></button></div>
      </form>
    </div>
  <?php endif; ?>

  <!-- Recent transactions -->
  <?php if (!empty($recentTx)): ?>
    <div class="card p-0 overflow-x-auto">
      <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= te('aggregation.recent_transactions') ?></div>
      <table class="table-brand">
        <thead><tr><th><?= te('aggregation.date') ?></th><th><?= te('aggregation.category') ?></th><th class="text-end">kg</th><th class="text-end"><?= te('aggregation.paid') ?></th><th><?= te('aggregation.seller') ?></th></tr></thead>
        <tbody>
          <?php foreach ($recentTx as $tx): ?>
            <tr>
              <td class="text-xs text-muted"><?= e(substr((string)($tx['transacted_at']??''),0,10)) ?></td>
              <td class="text-sm"><?= e($tx['category_name']??'-') ?></td>
              <td class="text-end text-sm"><?= number_format((float)$tx['weight_kg'],1) ?></td>
              <td class="text-end font-medium text-sm"><?= format_money((int)$tx['total_minor'],$currency) ?></td>
              <td class="text-sm text-muted"><?= e($tx['seller_name']??($tx['collector_name']??'-')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
