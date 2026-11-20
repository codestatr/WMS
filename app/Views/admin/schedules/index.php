<?php
$statusColors = ['scheduled'=>'badge-info','completed'=>'badge-success',
                 'cancelled'=>'badge-danger','rescheduled'=>'badge-warning'];
$statusIcons  = ['scheduled'=>'calendar','completed'=>'check','cancelled'=>'close','rescheduled'=>'refresh'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.schedules') ?></h2>
    <div class="flex gap-2">
      <?php if ($gate?->allows('schedules.manage')): ?>
        <form method="POST" action="/schedules/generate" class="inline">
          <?= csrf_field() ?>
          <?php if ($routeId): ?><input type="hidden" name="route_id" value="<?= $routeId ?>"><?php endif; ?>
          <button type="submit" class="btn-secondary text-sm"><?= ui_icon('settings') ?> Generate 30 days</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label for="from" class="form-label">From</label>
      <input type="date" id="from" name="from" value="<?= e($from) ?>" class="form-input">
    </div>
    <div>
      <label for="to" class="form-label">To</label>
      <input type="date" id="to" name="to" value="<?= e($to) ?>" class="form-input">
    </div>
    <div>
      <label for="route_id" class="form-label">Route</label>
      <select id="route_id" name="route_id" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($routes as $r): ?>
          <option value="<?= (int)$r['id'] ?>" <?= $routeId === (int)$r['id'] ? 'selected' : '' ?>>
            <?= e($r['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <a href="/schedules" class="btn-secondary"><?= te('action.cancel') ?></a>
  </form>

  <!-- Table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($schedules)): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('calendar', 'ui-icon text-4xl') ?>
        <p class="mt-2"><?= te('general.no_results') ?></p>
        <?php if ($gate?->allows('schedules.manage')): ?>
          <form method="POST" action="/schedules/generate" class="mt-4 inline">
            <?= csrf_field() ?>
            <button type="submit" class="btn-primary text-sm"><?= t('common.auto.generate_schedules_now') ?></button>
          </form>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <table class="table-brand" aria-label="Schedules">
        <thead>
          <tr>
            <th>Date</th>
            <th>Route</th>
            <th>Zone</th>
            <th>Vehicle</th>
            <th>Driver</th>
            <th>Holiday?</th>
            <th><?= te('common.status') ?: 'Status' ?></th>
            <th><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($schedules as $sched): ?>
            <tr>
              <td class="font-medium font-mono text-sm"><?= e(substr($sched['scheduled_date'],0,10)) ?></td>
              <td>
                <a href="/routes/<?= (int)$sched['route_id'] ?>" class="text-link hover:underline text-sm">
                  <?= e($sched['route_name']) ?>
                </a>
              </td>
              <td class="text-sm">
                <span class="inline-flex items-center gap-1">
                  <span style="background:<?= e($sched['zone_color'] ?? 'var(--text-muted)') ?>"
                        class="w-3 h-3 rounded-sm inline-block" aria-hidden="true"></span>
                  <?= e($sched['zone_name'] ?? '-') ?>
                </span>
              </td>
              <td class="font-mono text-xs"><?= e($sched['vehicle_reg'] ?? '-') ?></td>
              <td class="text-sm"><?= e($sched['driver_name'] ?? '-') ?></td>
              <td class="text-center text-xs"><?= $sched['is_holiday_reschedule'] ? ui_icon('refresh') : '' ?></td>
              <td>
                <span class="badge <?= $statusColors[$sched['status']] ?? 'badge-neutral' ?>">
                  <?= ui_icon($statusIcons[$sched['status']] ?? 'circle') ?>
                  <?= e(ucfirst($sched['status'])) ?>
                </span>
              </td>
              <td class="text-end whitespace-nowrap">
                <a href="/routes/<?= (int)$sched['route_id'] ?>/sheet?schedule_id=<?= (int)$sched['id'] ?>"
                   target="_blank" class="text-sm text-link hover:underline me-2"><?= ui_icon('printer') ?> Sheet</a>
                <?php if ($gate?->allows('schedules.manage') && $sched['status'] === 'scheduled'): ?>
                  <form method="POST" action="/schedules/<?= (int)$sched['id'] ?>/cancel" class="inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="text-sm text-red-600 hover:underline"
                            data-confirm="Cancel this schedule?">Cancel</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
