<?php /* Public collection calendar - next 30 days */ ?>
<div class="space-y-6">
  <div>
    <h1 class="text-2xl font-bold text-brand-800"><?= te('public.calendar_title') ?></h1>
    <p class="text-sm text-gray-500 mt-1"><?= te('public.calendar_subtitle') ?></p>
  </div>

  <!-- Zone filter -->
  <?php if (!empty($zones)): ?>
    <form method="GET" class="flex flex-wrap gap-2 items-center text-sm">
      <span class="text-gray-500"><?= te('public.filter_by_zone') ?>:</span>
      <a href="/calendar"
         class="px-3 py-1 rounded-full border <?= !$zoneId ? 'bg-brand-800 text-white border-brand-800' : 'border-gray-300 hover:bg-gray-100' ?>">
        <?= te('general.all') ?>
      </a>
      <?php foreach ($zones as $z): ?>
        <a href="/calendar?zone_id=<?= (int)$z['id'] ?>"
           class="px-3 py-1 rounded-full border <?= $zoneId===$z['id'] ? 'bg-brand-800 text-white border-brand-800' : 'border-gray-300 hover:bg-gray-100' ?>">
          <?= e($z['name']) ?>
        </a>
      <?php endforeach; ?>
    </form>
  <?php endif; ?>

  <!-- Calendar grid -->
  <?php if (empty($byDate)): ?>
    <div class="rounded-xl border border-gray-200 bg-white p-10 text-center text-gray-400">
      <?= ui_icon('calendar', 'ui-icon text-4xl') ?>
      <p class="mt-2"><?= te('public.no_upcoming_collections') ?></p>
    </div>
  <?php else: ?>
    <div class="space-y-3">
      <?php foreach ($byDate as $date => $slots): ?>
        <?php
        $dt      = new DateTime($date);
        $isToday = $date === $today;
        $isPast  = $date < $today;
        ?>
        <div class="rounded-xl border <?= $isToday ? 'border-brand-800 bg-brand-50' : 'border-gray-200 bg-white' ?> overflow-hidden">
          <div class="px-4 py-2 <?= $isToday ? 'bg-brand-800 text-white' : 'bg-gray-50 text-gray-700' ?> flex items-center justify-between">
            <span class="font-semibold">
              <?= $isToday ? 'Today: ' : '' ?>
              <?= e($dt->format('l, d M Y')) ?>
            </span>
            <span class="text-xs <?= $isToday ? 'text-white/80' : 'text-gray-400' ?>"><?= count($slots) ?> route<?= count($slots)>1?'s':'' ?></span>
          </div>
          <ul class="divide-y divide-gray-100">
            <?php foreach ($slots as $slot): ?>
              <li class="px-4 py-3 flex items-center gap-3">
                <?= ui_icon('trash', 'ui-icon text-xl') ?>
                <div>
                  <p class="text-sm font-medium text-gray-800"><?= e($slot['route_name']) ?></p>
                  <?php if ($slot['zone_name']): ?>
                    <p class="text-xs text-gray-400"><?= e($slot['zone_name']) ?></p>
                  <?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <p class="text-xs text-gray-400"><?= te('public.calendar_disclaimer') ?></p>
</div>
