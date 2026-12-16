<?php /* Buyback transactions list */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/aggregation" class="text-muted hover:text-base">← Centres</a>
    <h2 class="text-xl font-bold text-brand-800"><?= te('aggregation.buyback_transactions') ?></h2>
  </div>
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div><label class="form-label"><?= te('aggregation.centre') ?></label>
      <select name="centre_id" class="form-input">
        <option value=""><?= te('aggregation.all_centres') ?></option>
        <?php foreach ($centres as $c): ?><option value="<?= (int)$c['id'] ?>" <?= ($filters['centre_id']??'')===(string)$c['id']?'selected':'' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div><label class="form-label"><?= te('aggregation.from') ?></label><input type="date" name="from" value="<?= e($filters['from']??'') ?>" class="form-input"></div>
    <div><label class="form-label"><?= te('aggregation.to') ?></label><input type="date" name="to" value="<?= e($filters['to']??'') ?>" class="form-input"></div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if (array_filter($filters)): ?><a href="/aggregation/buybacks" class="btn-secondary"><?= te('action.clear') ?></a><?php endif; ?>
  </form>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted"><?= te('aggregation.no_transactions') ?></div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th><?= te('aggregation.date') ?></th><th><?= te('aggregation.centre') ?></th><th><?= te('aggregation.category') ?></th><th class="text-end">kg</th><th class="text-end"><?= te('aggregation.price_per_kg') ?></th><th class="text-end"><?= te('aggregation.total') ?></th><th><?= te('aggregation.seller') ?></th><th><?= te('aggregation.payment') ?></th></tr></thead>
        <tbody>
          <?php foreach ($result['data'] as $tx): ?>
            <tr>
              <td class="text-xs text-muted"><?= e(substr((string)($tx['transacted_at']??''),0,10)) ?></td>
              <td class="text-sm"><?= e($tx['centre_name']??'-') ?></td>
              <td class="text-sm"><?= e($tx['category_name']??'-') ?></td>
              <td class="text-end"><?= number_format((float)$tx['weight_kg'],1) ?></td>
              <td class="text-end text-xs text-muted"><?= format_money((int)$tx['price_minor_per_kg'],$currency) ?></td>
              <td class="text-end font-medium"><?= format_money((int)$tx['total_minor'],$currency) ?></td>
              <td class="text-sm text-muted"><?= e($tx['seller_name']??($tx['collector_name']??'-')) ?></td>
              <td class="text-xs text-muted"><?= e(wms_payment_method_label($tx['payment_method'] ?? 'cash')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
