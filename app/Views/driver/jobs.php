<?php
/**
 * Driver PWA - ordered stop list for the day.
 * Variables: $tasks, $date, $driver, $locale, $tenant
 */
$total     = count($tasks);
$done      = count(array_filter($tasks, fn($t) => in_array($t['status'], ['completed','skipped'])));
$pctDone   = $total > 0 ? (int) round($done / $total * 100) : 0;
?>
<div class="space-y-3">

  <!-- Day header -->
  <div class="pwa-header -mx-4 -mt-4 mb-2 flex items-center justify-between">
    <div>
      <h2 class="font-bold text-lg"><?= te('nav.pickups') ?></h2>
      <p class="text-sm opacity-80"><?= e(date('D d M Y', strtotime($date))) ?></p>
    </div>
    <a href="/driver/summary?date=<?= urlencode($date) ?>" class="text-sm opacity-80 hover:opacity-100 underline">
      Summary
    </a>
  </div>

  <!-- Progress bar -->
  <?php if ($total > 0): ?>
  <div class="card">
    <div class="flex justify-between text-sm mb-1">
      <span><?= $done ?> / <?= $total ?> stops</span>
      <span><?= $pctDone ?>%</span>
    </div>
    <div class="w-full bg-gray-200 rounded-full h-2" role="progressbar"
         aria-valuenow="<?= $pctDone ?>" aria-valuemin="0" aria-valuemax="100">
      <div class="h-2 rounded-full bg-brand-600" style="width:<?= $pctDone ?>%"></div>
    </div>
  </div>
  <?php endif; ?>

  <!-- Stop list -->
  <?php if (empty($tasks)): ?>
    <div class="card text-center py-10 text-muted">
      <?= ui_icon('check', 'ui-icon text-5xl') ?>
      <p class="mt-3 font-medium">No jobs assigned for today.</p>
    </div>
  <?php else: ?>
    <?php
    $statusBg = [
      'pending'     => 'bg-surface border-l-4 border-brand-600',
      'in_progress' => 'bg-blue-50 border-l-4 border-blue-500',
      'completed'   => 'bg-surface opacity-60 border-l-4 border-green-500',
      'skipped'     => 'bg-surface opacity-60 border-l-4 border-amber-400',
      'problem'     => 'bg-red-50 border-l-4 border-red-500',
    ];
    $statusLabel = [
      'pending'     => 'Pending',
      'in_progress' => 'In Progress',
      'completed'   => 'Done',
      'skipped'     => 'Skipped',
      'problem'     => 'Problem',
    ];
    ?>
    <?php foreach ($tasks as $i => $task): ?>
      <?php $st = $task['status']; ?>
      <a href="/driver/tasks/<?= (int)$task['id'] ?>"
         class="block card p-0 overflow-hidden no-underline <?= $statusBg[$st] ?? 'bg-surface' ?>"
         aria-label="Stop <?= $i + 1 ?>: <?= e($task['customer_name'] ?? '') ?>">
        <div class="flex items-start gap-3 p-4">
          <!-- Stop number -->
          <span class="w-8 h-8 rounded-full flex-shrink-0 flex items-center justify-center text-xs font-bold
                       <?= in_array($st,['completed','skipped']) ? 'bg-gray-200 text-gray-500' : 'bg-brand-800 text-white' ?>">
            <?= $i + 1 ?>
          </span>
          <!-- Details -->
          <div class="flex-1 min-w-0">
            <p class="font-semibold text-sm truncate"><?= e($task['customer_name'] ?? 'Location #' . $task['service_location_id']) ?></p>
            <?php if ($task['building_name'] || $task['plot_number']): ?>
              <p class="text-xs text-muted truncate"><?= e($task['building_name'] ?? $task['plot_number']) ?></p>
            <?php endif; ?>
            <?php if ($task['landmark']): ?>
              <p class="text-xs text-muted truncate italic"><?= e($task['landmark']) ?></p>
            <?php endif; ?>
            <?php if ($task['plus_code']): ?>
              <p class="font-mono text-xs text-muted"><?= e($task['plus_code']) ?></p>
            <?php endif; ?>
            <?php if ($task['caretaker_phone']): ?>
              <a href="tel:<?= e($task['caretaker_phone']) ?>"
                 class="inline-flex items-center gap-1 text-xs text-brand-800 mt-1"
                 onclick="event.stopPropagation()">
                <?= ui_icon('phone') ?> <?= e($task['caretaker_phone']) ?>
              </a>
            <?php endif; ?>
          </div>
          <!-- Status badge -->
          <span class="text-xs font-medium whitespace-nowrap mt-0.5">
            <?= $statusLabel[$st] ?? ucfirst($st) ?>
          </span>
          <span class="text-muted text-sm" aria-hidden="true">›</span>
        </div>
      </a>
    <?php endforeach; ?>
  <?php endif; ?>

  <!-- Floating action: map link -->
  <?php if (!empty($tasks)): ?>
  <div class="mt-4">
    <a href="/driver/map?date=<?= urlencode($date) ?>"
       class="btn-secondary w-full justify-center">
      <?= ui_icon('map') ?> View on Map
    </a>
  </div>
  <?php endif; ?>

</div>
