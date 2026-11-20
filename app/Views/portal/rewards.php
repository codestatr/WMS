<div class="space-y-5">
  <div class="flex items-end justify-between gap-4 flex-wrap">
    <div>
      <h1 class="text-xl font-bold text-brand-800">Rewards</h1>
      <p class="text-sm text-gray-500 mt-1">Use points earned from your service activity.</p>
    </div>
    <div class="rounded-md border border-brand-200 bg-brand-50 px-5 py-3 text-end">
      <p class="text-xs text-gray-500"><?= t('common.auto.available_points') ?></p>
      <p class="text-2xl font-bold text-brand-800"><?= number_format((int)$balance) ?></p>
    </div>
  </div>

  <section class="space-y-3" aria-labelledby="rewards-catalogue-title">
    <h2 id="rewards-catalogue-title" class="font-semibold"><?= t('common.auto.available_rewards') ?></h2>
    <?php if (empty($items)): ?>
      <div class="rounded-md border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">There are no rewards available right now.</div>
    <?php else: ?>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <?php foreach ($items as $item): ?>
          <article class="rounded-md border border-gray-200 bg-white p-4 space-y-3">
            <div class="flex justify-between gap-3">
              <div>
                <h3 class="font-semibold text-gray-900"><?= e($item['name']) ?></h3>
                <p class="text-xs text-gray-500 mt-1"><?= e(ucfirst(str_replace('_', ' ', $item['type']))) ?></p>
              </div>
              <p class="font-bold text-brand-800 whitespace-nowrap"><?= number_format((int)$item['points_cost']) ?> pts</p>
            </div>
            <?php if ((int)$item['value_minor'] > 0): ?>
              <p class="text-sm text-gray-600">Value: <?= format_money((int)$item['value_minor'], $item['currency_code'] ?: $tenant->currencyCode()) ?></p>
            <?php endif; ?>
            <form method="POST" action="/portal/rewards/<?= (int)$item['id'] ?>/redeem">
              <?= csrf_field() ?>
              <button type="submit" class="btn-primary w-full justify-center" <?= (int)$balance < (int)$item['points_cost'] ? 'disabled aria-disabled="true"' : '' ?>>
                <?= (int)$balance < (int)$item['points_cost'] ? 'Not enough points' : 'Redeem reward' ?>
              </button>
            </form>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="space-y-3" aria-labelledby="redemption-history-title">
    <h2 id="redemption-history-title" class="font-semibold"><?= t('common.auto.your_redemptions') ?></h2>
    <?php if (empty($redemptions)): ?>
      <div class="rounded-md border border-gray-200 bg-white p-6 text-sm text-gray-500">You have not redeemed a reward yet.</div>
    <?php else: ?>
      <div class="rounded-md border border-gray-200 bg-white divide-y divide-gray-100">
        <?php foreach ($redemptions as $redemption): ?>
          <div class="px-4 py-3 flex items-center justify-between gap-4">
            <div>
              <p class="text-sm font-medium"><?= e($redemption['reward_name']) ?></p>
              <p class="text-xs text-gray-500"><?= number_format((int)$redemption['points_spent']) ?> points · <?= e(date('d M Y', strtotime($redemption['created_at']))) ?></p>
            </div>
            <span class="badge <?= $redemption['status'] === 'fulfilled' ? 'badge-success' : ($redemption['status'] === 'cancelled' ? 'badge-neutral' : 'badge-warning') ?>">
              <?= e(ucfirst($redemption['status'])) ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
