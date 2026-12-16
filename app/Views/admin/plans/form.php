<?php
$isEdit = $plan !== null;
$old = $old ?? ($plan ?? []);
$errors = $errors ?? [];
$currency = $tenant?->currencyCode() ?? 'KES';
$priceFactor = match (strtoupper($currency)) {
  'UGX', 'TZS', 'RWF', 'BIF' => 1,
  default => 100,
};
$priceValue = $old['price_amount'] ?? (isset($old['price_minor'])
  ? number_format(((int) $old['price_minor']) / $priceFactor, $priceFactor === 1 ? 0 : 2, '.', '')
  : '0.00');
?>
<div class="max-w-xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/plans" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>

  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" action="<?= $isEdit ? '/plans/'.(int)$plan['id'] : '/plans' ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>
    <div class="card space-y-4">

      <div>
        <label for="name" class="form-label">Plan Name *</label>
        <input type="text" id="name" name="name" value="<?= e($old['name'] ?? '') ?>"
               class="form-input <?= !empty($errors['name']) ? 'border-red-500' : '' ?>" required>
        <?php if (!empty($errors['name'])): ?><p class="form-error"><?= e($errors['name'][0]) ?></p><?php endif; ?>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label for="frequency" class="form-label">Collection Frequency *</label>
          <select id="frequency" name="frequency" class="form-input" required>
            <?php foreach (['daily','weekly','biweekly','monthly','custom'] as $f): ?>
              <option value="<?= e($f) ?>" <?= ($old['frequency'] ?? 'weekly') === $f ? 'selected' : '' ?>>
                <?= e(ucfirst($f)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="billing_cycle" class="form-label">Billing Cycle *</label>
          <select id="billing_cycle" name="billing_cycle" class="form-input" required>
            <?php foreach (['daily','weekly','monthly'] as $b): ?>
              <option value="<?= e($b) ?>" <?= ($old['billing_cycle'] ?? 'monthly') === $b ? 'selected' : '' ?>>
                <?= e(ucfirst($b)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="payment_model" class="form-label">Payment Model *</label>
          <select id="payment_model" name="payment_model" class="form-input" required>
            <?php foreach (['subscription','pay_per_pickup','pay_per_bag','prepaid_wallet'] as $m): ?>
              <option value="<?= e($m) ?>" <?= ($old['payment_model'] ?? 'subscription') === $m ? 'selected' : '' ?>>
                <?= e(ucwords(str_replace('_', ' ', $m))) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="price_amount" class="form-label">Price (<?= e($currency) ?>) *</label>
          <input type="number" id="price_amount" name="price_amount"
                 value="<?= e($priceValue) ?>" min="0" step="<?= $priceFactor === 1 ? '1' : '0.01' ?>"
                 class="form-input <?= !empty($errors['price_amount']) ? 'border-red-500' : '' ?>" required>
          <?php if (!empty($errors['price_amount'])): ?><p class="form-error"><?= e($errors['price_amount'][0]) ?></p><?php endif; ?>
        </div>
        <div>
          <label for="bin_size" class="form-label">Bin Size (optional)</label>
          <input type="text" id="bin_size" name="bin_size" value="<?= e($old['bin_size'] ?? '') ?>"
                 class="form-input" placeholder="120L, 240L…">
        </div>
        <div>
          <label for="sort_order" class="form-label"><?= t('common.auto.sort_order') ?></label>
          <input type="number" id="sort_order" name="sort_order"
                 value="<?= e($old['sort_order'] ?? 0) ?>" class="form-input" min="0">
        </div>
      </div>

      <?php if ($isEdit): ?>
        <label class="flex items-center gap-2 cursor-pointer text-sm">
          <input type="checkbox" name="is_active" value="1" class="h-4 w-4"
                 <?= ($old['is_active'] ?? 1) ? 'checked' : '' ?>>
          Active (visible to customers)
        </label>
      <?php endif; ?>

    </div>

    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="/plans" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
