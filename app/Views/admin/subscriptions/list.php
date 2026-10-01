<?php
$statuses = ['active', 'pending', 'paused', 'cancelled', 'expired'];
$statusIcons = ['active' => 'check', 'pending' => 'clock', 'paused' => 'pause', 'cancelled' => 'close', 'expired' => 'close'];
$currency = $tenant?->currencyCode() ?? 'KES';
$page = (int) ($pagination['page'] ?? 1);
$lastPage = (int) ($pagination['last_page'] ?? 1);
?>
<div class="space-y-5">
  <header class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="text-xl font-bold text-base"><?= e($title) ?></h1>
      <p class="text-sm text-muted mt-1"><?= te('subscriptions.count', ['count' => number_format((int) ($pagination['total'] ?? 0))]) ?></p>
    </div>
    <?php if ($gate?->allows('plans.manage')): ?>
      <a href="/plans" class="btn-secondary text-sm"><?= te('nav.plans') ?></a>
    <?php endif; ?>
  </header>

  <form method="GET" action="/subscriptions" class="card flex flex-wrap items-end gap-3">
    <div class="flex-1 min-w-48">
      <label class="form-label" for="subscription-search"><?= te('action.search') ?></label>
      <input id="subscription-search" class="form-input" type="search" name="q"
             value="<?= e($filters['q'] ?? '') ?>" placeholder="<?= te('subscriptions.search_hint') ?>">
    </div>
    <div class="w-full sm:w-48">
      <label class="form-label" for="subscription-status"><?= te('common.status') ?></label>
      <select id="subscription-status" class="form-input" name="status">
        <option value=""><?= te('subscriptions.all_statuses') ?></option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= e($status) ?>" <?= ($filters['status'] ?? '') === $status ? 'selected' : '' ?>>
            <?= te("status.{$status}") ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn-primary" type="submit"><?= te('action.filter') ?: 'Filter' ?></button>
    <?php if (!empty($filters['q']) || !empty($filters['status'])): ?>
      <a class="btn-secondary" href="/subscriptions"><?= te('action.clear') ?></a>
    <?php endif; ?>
  </form>

  <section class="card p-0 overflow-hidden" aria-label="<?= te('nav.subscriptions') ?>">
    <?php if (empty($subscriptions)): ?>
      <p class="px-4 py-10 text-center text-muted">
        <?= te('subscriptions.no_matches') ?>
      </p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="table-brand">
          <thead>
            <tr>
              <th><?= te('subscriptions.customer') ?></th>
              <th><?= te('subscriptions.plan') ?></th>
              <th><?= te('subscriptions.location') ?></th>
              <th><?= te('subscriptions.billing') ?></th>
              <th><?= te('subscriptions.amount') ?></th>
              <th><?= te('subscriptions.next_billing') ?></th>
              <th><?= te('common.status') ?: 'Status' ?></th>
              <th><span class="sr-only"><?= te('common.actions') ?></span></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($subscriptions as $sub): ?>
              <?php $amount = (int) ($sub['price_override_minor'] ?? $sub['plan_price_minor'] ?? 0); ?>
              <tr>
                <td>
                  <a class="font-medium text-link hover:underline"
                     href="/customers/<?= (int) $sub['customer_id'] ?>/subscriptions">
                    <?= e($sub['customer_name']) ?>
                  </a>
                  <?php if (!empty($sub['customer_phone'])): ?>
                    <div class="text-xs text-muted"><?= e($sub['customer_phone']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="font-medium"><?= e($sub['plan_name']) ?></span>
                  <div class="text-xs text-muted"><?= te('subscriptions.frequency_collection', ['frequency' => te('subscriptions.frequency.' . $sub['frequency'])]) ?></div>
                </td>
                <td class="text-sm"><?= e($sub['location_label'] ?? $sub['plus_code'] ?? '-') ?></td>
                <td class="text-sm"><?= te('subscriptions.cycle.' . $sub['billing_cycle']) ?></td>
                <td class="font-medium whitespace-nowrap"><?= format_money($amount, $sub['currency_code'] ?? $currency) ?></td>
                <td class="text-sm whitespace-nowrap"><?= e(substr($sub['next_billing'] ?? '-', 0, 10)) ?></td>
                <td><span class="badge badge-<?= $sub['status'] === 'active' ? 'success' : (in_array($sub['status'], ['paused','pending'], true) ? 'warning' : 'neutral') ?>">
                  <?= ui_icon($statusIcons[$sub['status']] ?? 'circle') ?>
                  <?= te('status.' . $sub['status']) ?>
                </span></td>
                <td class="text-end whitespace-nowrap">
                  <a class="text-sm text-link hover:underline"
                     href="/customers/<?= (int) $sub['customer_id'] ?>/subscriptions"><?= te('subscriptions.manage') ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($lastPage > 1): ?>
        <nav class="flex items-center justify-between gap-3 border-t border-surface px-4 py-3" aria-label="<?= te('pagination.label') ?>">
          <span class="text-sm text-muted"><?= te('subscriptions.page', ['page' => $page, 'last' => $lastPage]) ?></span>
          <div class="flex gap-2">
            <?php if ($page > 1): ?>
              <a class="btn-secondary text-sm" href="<?= e('/subscriptions?' . http_build_query(['q' => $filters['q'], 'status' => $filters['status'], 'page' => $page - 1])) ?>"><?= te('pagination.previous') ?></a>
            <?php endif; ?>
            <?php if ($page < $lastPage): ?>
              <a class="btn-secondary text-sm" href="<?= e('/subscriptions?' . http_build_query(['q' => $filters['q'], 'status' => $filters['status'], 'page' => $page + 1])) ?>"><?= te('pagination.next') ?></a>
            <?php endif; ?>
          </div>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
