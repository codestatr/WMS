<?php
$statusColors = ['sent'=>'badge-info','overdue'=>'badge-danger','paid'=>'badge-success','partially_paid'=>'badge-warning','draft'=>'badge-neutral'];
?>
<div class="space-y-5">
  <header class="flex flex-wrap items-end justify-between gap-3 border-b border-surface pb-4">
    <div>
      <p class="text-xs font-medium uppercase tracking-wider text-muted"><?= e(date('l, d F Y')) ?></p>
      <h1 class="mt-1 text-xl font-semibold tracking-tight text-gray-900">Welcome, <?= e($customer['name']) ?></h1>
    </div>
    <a href="/portal/pickups" class="btn-primary"><?= t('common.auto.request_a_pickup') ?><span aria-hidden="true">→</span></a>
  </header>

  <section aria-label="Account summary" class="grid grid-cols-2 gap-x-4 sm:grid-cols-4">
    <a href="/portal/invoices" class="metric-link border-t border-surface py-3">
      <p class="metric-value text-lg font-semibold tabular-nums <?= $outstanding > 0 ? 'text-red-700' : 'text-green-700' ?>">
        <?= format_money($outstanding, $currency) ?>
      </p>
      <p class="mt-1 text-xs font-medium uppercase tracking-wider text-muted"><?= t('common.auto.outstanding') ?></p>
    </a>
    <a href="/portal/pickups" class="metric-link border-t border-surface py-3">
      <p class="metric-value text-lg font-semibold tabular-nums text-gray-900">
        <?= $nextCollection ? date('d M', strtotime($nextCollection['scheduled_date'])) : '-' ?>
      </p>
      <p class="mt-1 text-xs font-medium uppercase tracking-wider text-muted"><?= t('common.auto.next_collection') ?></p>
    </a>
    <a href="/portal/tickets" class="metric-link border-t border-surface py-3">
      <p class="metric-value text-lg font-semibold tabular-nums <?= $openTickets > 0 ? 'text-orange-700' : 'text-green-700' ?>">
        <?= $openTickets ?>
      </p>
      <p class="mt-1 text-xs font-medium uppercase tracking-wider text-muted"><?= t('common.auto.open_tickets') ?></p>
    </a>
    <a href="/portal/rewards" class="metric-link border-t border-surface py-3">
      <p class="metric-value text-lg font-semibold tabular-nums text-gray-900"><?= number_format($points) ?></p>
      <p class="mt-1 text-xs font-medium uppercase tracking-wider text-muted"><?= t('common.auto.reward_points') ?></p>
    </a>
  </section>

  <?php if ($subscription): ?>
    <section aria-label="Subscription" class="grid gap-3 border-y border-surface py-3 sm:grid-cols-2">
      <div>
        <p class="text-xs font-medium uppercase tracking-wider text-muted"><?= t('common.auto.subscription') ?></p>
        <p class="mt-1 text-sm font-semibold text-gray-900"><?= e($subscription['plan_name']) ?></p>
        <p class="text-sm text-muted"><?= e(ucfirst($subscription['frequency'])) ?> collection</p>
      </div>
      <div class="sm:text-end">
        <p class="text-xs font-medium uppercase tracking-wider text-muted"><?= t('common.auto.next_billing') ?></p>
        <p class="mt-1 text-sm font-medium text-gray-900"><?= $subscription['next_billing'] ? e(date('d M Y', strtotime($subscription['next_billing']))) : '-' ?></p>
      </div>
    </section>
  <?php endif; ?>

  <?php if (!empty($recentInvoices)): ?>
    <section aria-labelledby="recent-invoices-heading">
      <div class="flex items-center justify-between border-t border-surface py-3">
        <h2 id="recent-invoices-heading" class="text-sm font-semibold tracking-tight text-gray-900"><?= t('common.auto.recent_invoices') ?></h2>
        <a href="/portal/invoices" class="text-sm text-link"><?= t('common.auto.view_all') ?><span aria-hidden="true">→</span></a>
      </div>
      <ul class="divide-y divide-surface">
        <?php foreach ($recentInvoices as $inv): ?>
          <li>
            <a href="/portal/invoices/<?= (int)$inv['id'] ?>" class="flex items-center justify-between gap-4 py-3 hover:bg-surface-tint">
              <div class="min-w-0">
                <p class="truncate text-sm font-medium text-gray-900"><?= e($inv['invoice_number']) ?></p>
                <p class="text-xs text-muted"><?= e(date('d M Y', strtotime($inv['issued_at'] ?? 'now'))) ?></p>
              </div>
              <div class="shrink-0 text-end">
                <p class="text-sm font-semibold tabular-nums text-gray-900"><?= format_money((int)$inv['total_minor'], $inv['currency_code']) ?></p>
                <span class="badge <?= $statusColors[$inv['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst(str_replace('_',' ',$inv['status']))) ?></span>
              </div>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <section aria-labelledby="account-actions-heading">
    <h2 id="account-actions-heading" class="border-t border-surface py-3 text-sm font-semibold tracking-tight text-gray-900"><?= t('common.auto.account_actions') ?></h2>
    <ul class="grid gap-x-5 sm:grid-cols-3">
      <li class="border-t border-surface">
        <a href="/portal/tickets" class="block py-3">
          <span class="text-sm font-medium text-gray-900"><?= t('common.auto.contact_support') ?></span>
          <span class="mt-0.5 block text-xs text-muted"><?= t('common.auto.open_or_review_a_support_ticket') ?></span>
        </a>
      </li>
      <li class="border-t border-surface">
        <a href="/portal/payments" class="block py-3">
          <span class="text-sm font-medium text-gray-900"><?= t('common.auto.payment_history') ?></span>
          <span class="mt-0.5 block text-xs text-muted"><?= t('common.auto.review_account_payments') ?></span>
        </a>
      </li>
      <li class="border-t border-surface">
        <a href="/portal/rewards" class="block py-3">
          <span class="text-sm font-medium text-gray-900">Rewards</span>
          <span class="mt-0.5 block text-xs text-muted"><?= t('common.auto.check_points_and_available_rewards') ?></span>
        </a>
      </li>
    </ul>
  </section>
</div>
