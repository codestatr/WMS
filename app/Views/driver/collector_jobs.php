<?php
/**
 * Collector PWA - simple USSD-style job list.
 * Big buttons, minimal text, step-by-step flow.
 * Variables: $tasks, $date, $collector, $earnings, $locale, $tenant
 */
$currency = $tenant?->currencyCode() ?? 'KES';
$pending  = (int) ($earnings['pending_minor'] ?? 0);
?>
<div class="space-y-4">

  <!-- Header with earnings badge -->
  <div class="pwa-header -mx-4 -mt-4 mb-2 flex items-center justify-between">
    <div>
      <h2 class="font-bold text-lg">My Jobs</h2>
      <p class="text-sm opacity-80"><?= e(date('D d M Y', strtotime($date))) ?></p>
    </div>
    <?php if ($pending > 0): ?>
      <div class="text-end">
        <p class="text-xs opacity-70"><?= t('common.auto.pending_earnings') ?></p>
        <p class="font-bold text-sm"><?= format_money($pending, $currency) ?></p>
      </div>
    <?php endif; ?>
  </div>

  <form method="GET" action="/collector/jobs" class="card flex items-end gap-3">
    <div class="flex-1">
      <label for="jobs-date" class="form-label text-xs"><?= t('common.auto.view_jobs_for') ?></label>
      <input id="jobs-date" type="date" name="date" value="<?= e($date) ?>" class="form-input" required>
    </div>
    <button type="submit" class="btn-secondary">View</button>
  </form>

  <!-- Jobs -->
  <?php if (empty($tasks)): ?>
    <div class="card text-center py-10 text-muted">
      <?= ui_icon('check', 'ui-icon text-5xl') ?>
      <p class="mt-3 font-semibold">No assigned jobs for this date.</p>
      <p class="text-sm mt-1">Choose another date or ask your supervisor to assign a collection task.</p>
      <p class="text-sm mt-3">Assigned jobs let you record collections, capture GPS and photo proof, skip a stop with a reason, or report a problem.</p>
    </div>
  <?php else: ?>
    <?php foreach ($tasks as $i => $t): ?>
      <?php $done = in_array($t['status'],['completed','skipped','problem','missed'], true); ?>
      <a href="/driver/tasks/<?= (int)$t['id'] ?>"
         class="block card p-4 border-l-4 <?= $done ? 'opacity-60 border-gray-300' : 'border-brand-800' ?>">
        <div class="flex items-center gap-3">
          <span class="w-10 h-10 rounded-sm flex-shrink-0 flex items-center justify-center font-bold text-sm
                       <?= $done ? 'bg-gray-200 text-gray-500' : 'bg-brand-800 text-white' ?>">
            <?= $i + 1 ?>
          </span>
          <div class="flex-1 min-w-0">
            <p class="font-semibold text-sm truncate"><?= e($t['customer_name'] ?? 'Location') ?></p>
            <?php if ($t['landmark']): ?>
              <p class="text-xs text-muted truncate"><?= e($t['landmark']) ?></p>
            <?php endif; ?>
            <?php if ($t['plus_code']): ?>
              <p class="font-mono text-xs text-muted"><?= e($t['plus_code']) ?></p>
            <?php endif; ?>
          </div>
          <span class="text-xs font-medium <?= $done ? 'text-muted' : 'text-brand-800' ?>">
            <?= e(ucwords(str_replace('_', ' ', $t['status']))) ?>
          </span>
        </div>
      </a>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if (!empty($tasks)): ?>
    <a href="/collector/map?date=<?= urlencode($date) ?>" class="btn-secondary w-full justify-center text-sm">
      <?= ui_icon('map') ?> View stops on map
    </a>
  <?php endif; ?>

  <!-- Earnings summary link -->
  <a href="/collector/earnings" class="btn-secondary w-full justify-center text-sm">
    <?= ui_icon('money') ?> My Earnings
  </a>

</div>
