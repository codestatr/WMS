<?php
$statusColors = ['sent'=>'badge-info','overdue'=>'badge-danger','paid'=>'badge-success','partially_paid'=>'badge-warning','draft'=>'badge-neutral'];
?>
<div class="space-y-5">
  <section class="rounded-2xl p-5 sm:p-7 text-white overflow-hidden" style="background:linear-gradient(120deg,var(--primary),color-mix(in srgb,var(--primary) 72%,#0f172a));color:var(--on-primary)">
    <p class="text-sm opacity-85"><?= e(date('l, d F Y')) ?></p>
    <h1 class="text-2xl sm:text-3xl font-bold mt-1">Welcome, <?= e($customer['name']) ?></h1>
    <p class="text-sm opacity-85 mt-2">Your service, account and support in one place.</p>
    <a href="/portal/pickups" class="inline-flex mt-5 rounded-lg bg-white px-4 py-2 text-sm font-semibold text-gray-900 hover:bg-gray-100">Request a pickup <span class="ms-2" aria-hidden="true">→</span></a>
  </section>

  <!-- KPI strip -->
  <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
    <a href="/portal/invoices" class="bg-white rounded-2xl border border-gray-200 p-4 sm:p-5 text-center hover:border-brand-300 hover:shadow-md transition-all group">
      <p class="text-xl font-bold <?= $outstanding > 0 ? 'text-red-600' : 'text-green-700' ?>">
        <?= format_money($outstanding, $currency) ?>
      </p>
      <p class="text-xs text-gray-400 mt-0.5">Outstanding</p>
    </a>
    <a href="/portal/pickups" class="bg-white rounded-2xl border border-gray-200 p-4 sm:p-5 text-center hover:border-brand-300 hover:shadow-md transition-all">
      <p class="text-xl font-bold text-brand-800">
        <?= $nextCollection ? date('d M', strtotime($nextCollection['scheduled_date'])) : '-' ?>
      </p>
      <p class="text-xs text-gray-400 mt-0.5">Next Collection</p>
    </a>
    <a href="/portal/tickets" class="bg-white rounded-2xl border border-gray-200 p-4 sm:p-5 text-center hover:border-brand-300 hover:shadow-md transition-all">
      <p class="text-xl font-bold <?= $openTickets > 0 ? 'text-orange-600' : 'text-green-700' ?>">
        <?= $openTickets ?>
      </p>
      <p class="text-xs text-gray-400 mt-0.5">Open Tickets</p>
    </a>
    <a href="/portal/rewards" class="bg-white rounded-2xl border border-gray-200 p-4 sm:p-5 text-center hover:border-brand-300 hover:shadow-md transition-all">
      <p class="text-xl font-bold text-brand-800"><?= number_format($points) ?></p>
      <p class="text-xs text-gray-400 mt-0.5">Reward Points</p>
    </a>
  </div>

  <!-- Subscription status -->
  <?php if ($subscription): ?>
    <div class="bg-brand-50 border border-brand-200 rounded-xl p-4 flex items-center justify-between flex-wrap gap-3">
      <div>
        <p class="font-semibold text-brand-800"><?= e($subscription['plan_name']) ?></p>
        <p class="text-sm text-brand-700"><?= e(ucfirst($subscription['frequency'])) ?> collection</p>
      </div>
      <div class="text-end">
        <p class="text-xs text-gray-500">Next billing</p>
        <p class="text-sm font-medium"><?= $subscription['next_billing'] ? e(date('d M Y', strtotime($subscription['next_billing']))) : '-' ?></p>
      </div>
    </div>
  <?php endif; ?>

  <!-- Recent invoices -->
  <?php if (!empty($recentInvoices)): ?>
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
      <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
        <h2 class="font-semibold text-sm">Recent Invoices</h2>
        <a href="/portal/invoices" class="text-xs text-brand-800 hover:underline">View all →</a>
      </div>
      <ul class="divide-y divide-gray-100">
        <?php foreach ($recentInvoices as $inv): ?>
          <li>
            <a href="/portal/invoices/<?= (int)$inv['id'] ?>"
               class="flex items-center justify-between px-4 py-3 hover:bg-gray-50">
              <div>
                <p class="text-sm font-medium"><?= e($inv['invoice_number']) ?></p>
                <p class="text-xs text-gray-400"><?= e(date('d M Y', strtotime($inv['issued_at'] ?? 'now'))) ?></p>
              </div>
              <div class="text-end">
                <p class="text-sm font-semibold"><?= format_money((int)$inv['total_minor'], $inv['currency_code']) ?></p>
                <span class="badge <?= $statusColors[$inv['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst(str_replace('_',' ',$inv['status']))) ?></span>
              </div>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <!-- Quick actions -->
  <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
    <a href="/portal/pickups" class="bg-white rounded-xl border border-gray-200 p-4 flex items-center gap-3 hover:border-brand-300 transition-colors">
      <div><p class="text-sm font-medium">Request Pickup</p><p class="text-xs text-gray-400">Bulky, e-waste, garden</p></div>
    </a>
    <a href="/portal/tickets" class="bg-white rounded-xl border border-gray-200 p-4 flex items-center gap-3 hover:border-brand-300 transition-colors">
      <div><p class="text-sm font-medium">Get Support</p><p class="text-xs text-gray-400">Open a support ticket</p></div>
    </a>
    <a href="/portal/payments" class="bg-white rounded-xl border border-gray-200 p-4 flex items-center gap-3 hover:border-brand-300 transition-colors">
      <div><p class="text-sm font-medium">Payments</p><p class="text-xs text-gray-400">View payment history</p></div>
    </a>
    <a href="/portal/rewards" class="bg-white rounded-xl border border-gray-200 p-4 flex items-center gap-3 hover:border-brand-300 transition-colors">
      <div><p class="text-sm font-medium">Rewards</p><p class="text-xs text-gray-400">Use your reward points</p></div>
    </a>
  </div>
</div>
