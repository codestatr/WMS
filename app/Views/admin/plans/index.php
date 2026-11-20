<?php $currency = $tenant?->currencyCode() ?? 'KES'; ?>
<div class="space-y-4">
  <div class="flex items-center justify-between">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.plans') ?: 'Service Plans' ?></h2>
    <?php if ($gate?->allows('plans.manage')): ?>
      <a href="/plans/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
    <?php endif; ?>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
    <?php foreach ($plans as $plan): ?>
      <div class="card space-y-3">
        <div class="flex items-start justify-between">
          <div>
            <h3 class="font-semibold text-brand-800"><?= e($plan['name']) ?></h3>
            <p class="text-sm text-muted"><?= e(ucfirst($plan['frequency'])) ?> collection</p>
          </div>
          <span class="badge <?= $plan['is_active'] ? 'badge-success' : 'badge-neutral' ?>">
            <?= ui_icon($plan['is_active'] ? 'check' : 'circle') ?>
            <?= $plan['is_active'] ? te('status.active') : te('status.inactive') ?>
          </span>
        </div>
        <p class="text-2xl font-bold text-brand-800">
          <?= format_money((int) $plan['price_minor'], $currency) ?>
          <span class="text-sm font-normal text-muted">/ <?= e($plan['billing_cycle']) ?></span>
        </p>
        <dl class="text-sm space-y-1">
          <div class="flex justify-between">
            <dt class="text-muted"><?= t('common.auto.payment_model') ?></dt>
            <dd><?= e(ucwords(str_replace('_', ' ', $plan['payment_model']))) ?></dd>
          </div>
          <?php if ($plan['bin_size']): ?>
          <div class="flex justify-between">
            <dt class="text-muted">Bin size</dt>
            <dd><?= e($plan['bin_size']) ?></dd>
          </div>
          <?php endif; ?>
          <?php if ($plan['category_name']): ?>
          <div class="flex justify-between">
            <dt class="text-muted"><?= t('common.auto.waste_type') ?></dt>
            <dd class="flex items-center gap-1">
              <span style="color:<?= e($plan['category_color'] ?? 'var(--text-muted)') ?>" aria-hidden="true">●</span>
              <?= e($plan['category_name']) ?>
            </dd>
          </div>
          <?php endif; ?>
        </dl>
        <?php if ($gate?->allows('plans.manage')): ?>
          <div class="flex gap-2 pt-1 border-t border-surface">
            <a href="/plans/<?= (int) $plan['id'] ?>/edit" class="btn-secondary text-xs flex-1 justify-center">
              <?= te('action.edit') ?>
            </a>
            <form method="POST" action="/plans/<?= (int) $plan['id'] ?>">
              <?= csrf_field() ?><input type="hidden" name="_method" value="DELETE">
              <button type="submit" class="btn-danger text-xs"
                      data-confirm="<?= te('general.confirm_delete') ?>">
                <?= te('action.delete') ?>
              </button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <?php if (empty($plans)): ?>
      <div class="col-span-3 text-center text-muted py-8">
        <?= ui_icon('clipboard', 'ui-icon text-4xl') ?>
        <p class="mt-2"><?= te('general.no_results') ?></p>
      </div>
    <?php endif; ?>
  </div>
</div>
