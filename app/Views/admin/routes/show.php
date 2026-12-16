<?php /* Route detail with ordered stops, drag-drop reorder, optimize button */ ?>
<div class="max-w-4xl space-y-6">
  <div class="flex items-start justify-between gap-4 flex-wrap">
    <div>
      <nav class="text-sm text-muted mb-1"><a href="/routes" class="hover:text-primary">Routes</a> / <span><?= e($route['name']) ?></span></nav>
      <h2 class="text-xl font-bold text-brand-800"><?= e($route['name']) ?></h2>
      <p class="text-muted text-sm mt-0.5">
        <?= e($route['zone_name'] ?? '') ?>
        <?php if ($route['vehicle_reg'] ?? null): ?> · <?= ui_icon('truck') ?> <?= e($route['vehicle_reg']) ?><?php endif; ?>
        <?php if ($route['driver_name'] ?? null): ?> · <?= ui_icon('user') ?> <?= e($route['driver_name']) ?><?php endif; ?>
      </p>
    </div>
    <div class="flex gap-2 flex-wrap">
      <?php if ($gate?->allows('routes.manage')): ?>
        <button id="btn-optimize" type="button" class="btn-secondary text-sm"><?= ui_icon('map') ?> Optimize</button>
        <a href="/routes/<?= (int)$route['id'] ?>/edit" class="btn-secondary text-sm"><?= te('action.edit') ?></a>
      <?php endif; ?>
      <a href="/schedules?route_id=<?= (int)$route['id'] ?>" class="btn-secondary text-sm"><?= ui_icon('calendar') ?> <?= t('common.auto.schedules') ?></a>
      <a href="/routes/<?= (int)$route['id'] ?>/sheet" class="btn-secondary text-sm print:hidden"><?= ui_icon('printer') ?> <?= t('common.auto.route_sheet') ?></a>
    </div>
  </div>

  <!-- Stops list -->
  <div class="card p-0">
    <div class="px-4 py-3 border-b border-surface flex items-center justify-between">
      <h3 class="font-semibold">Stops (<?= count($stops) ?>)</h3>
      <?php if ($gate?->allows('routes.manage')): ?>
        <button type="button" class="btn-secondary text-sm" onclick="document.getElementById('add-stop-form').classList.toggle('hidden')">
          + Add Stop
        </button>
      <?php endif; ?>
    </div>

    <!-- Add stop form -->
    <form id="add-stop-form" method="POST" action="/routes/<?= (int)$route['id'] ?>/stops" class="hidden p-4 bg-surface-tint border-b border-surface">
      <?= csrf_field() ?>
      <div class="flex gap-3 items-end flex-wrap">
        <div class="flex-1 min-w-40">
          <label for="stop_loc_id" class="form-label text-xs">Service location</label>
          <select id="stop_loc_id" name="service_location_id" class="form-input" required>
            <option value="">Select a customer location</option>
            <?php foreach (($locations ?? []) as $location): ?>
              <?php
                $locationParts = array_filter([
                  $location['customer_name'] ?? '',
                  $location['label'] ?? '',
                  $location['building_name'] ?? '',
                  $location['plot_number'] ?? '',
                  $location['plus_code'] ?? '',
                ], static fn($part) => trim((string) $part) !== '');
              ?>
              <option value="<?= (int) $location['id'] ?>"><?= e(implode(' · ', $locationParts)) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (empty($locations)): ?><p class="text-xs text-muted mt-1">Create a service location for a customer before adding a route stop.</p><?php endif; ?>
        </div>
        <button type="submit" class="btn-primary text-sm"><?= te('action.save') ?></button>
      </div>
    </form>

    <?php if (empty($stops)): ?>
      <p class="px-4 py-6 text-muted text-center">No stops yet. Add service locations to this route.</p>
    <?php else: ?>
      <ul id="stops-list" class="divide-y divide-surface" aria-label="Route stops">
        <?php foreach ($stops as $i => $stop): ?>
          <li class="stop-item flex items-start gap-3 px-4 py-3 hover:bg-surface-tint"
              data-id="<?= (int)$stop['id'] ?>">
            <?php if ($gate?->allows('routes.manage')): ?>
              <span class="drag-handle cursor-grab text-muted mt-0.5 text-lg select-none" aria-hidden="true" title="Drag to reorder">⋮⋮</span>
            <?php endif; ?>
            <span class="w-7 h-7 rounded-sm bg-brand-800 text-white text-xs font-bold flex items-center justify-center flex-shrink-0 mt-0.5">
              <?= $i + 1 ?>
            </span>
            <div class="flex-1 min-w-0">
              <p class="font-medium text-sm truncate">
                <?= e($stop['customer_name'] ?? $stop['location_label'] ?? 'Location #'.$stop['service_location_id']) ?>
              </p>
              <?php if ($stop['plus_code']): ?>
                <p class="font-mono text-xs text-muted"><?= e($stop['plus_code']) ?></p>
              <?php endif; ?>
              <?php if ($stop['landmark']): ?>
                <p class="text-xs text-muted truncate"><?= e($stop['landmark']) ?></p>
              <?php endif; ?>
              <?php if ($stop['caretaker_phone']): ?>
                <p class="text-xs text-muted"><?= ui_icon('phone') ?> <?= e($stop['caretaker_phone']) ?></p>
              <?php endif; ?>
            </div>
            <?php if ($gate?->allows('routes.manage')): ?>
              <form method="POST" action="/routes/<?= (int)$route['id'] ?>/stops/<?= (int)$stop['id'] ?>/remove">
                <?= csrf_field() ?>
                <button type="submit" class="text-red-500 hover:text-red-700 text-sm mt-0.5" aria-label="Remove stop"
                        data-confirm="Remove this stop?"><?= ui_icon('close') ?></button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>

<!-- Drag-drop reorder + optimize -->
<script>
(function () {
  const list = document.getElementById('stops-list');
  if (!list || !<?= $gate?->allows('routes.manage') ? 'true' : 'false' ?>) return;

  let dragged = null;

  list.querySelectorAll('.stop-item').forEach(item => {
    item.setAttribute('draggable', 'true');
    item.addEventListener('dragstart', e => { dragged = item; item.classList.add('opacity-50'); });
    item.addEventListener('dragend',   e => { dragged = null; item.classList.remove('opacity-50'); saveOrder(); });
    item.addEventListener('dragover',  e => {
      e.preventDefault();
      const after = getDragAfterElement(list, e.clientY);
      if (after === null) list.appendChild(dragged);
      else list.insertBefore(dragged, after);
    });
  });

  function getDragAfterElement(container, y) {
    const els = [...container.querySelectorAll('.stop-item:not(.opacity-50)')];
    return els.reduce((closest, child) => {
      const box = child.getBoundingClientRect();
      const offset = y - box.top - box.height / 2;
      return offset < 0 && offset > (closest.offset ?? -Infinity)
        ? { offset, element: child } : closest;
    }, {}).element ?? null;
  }

  function saveOrder() {
    const order = [...list.querySelectorAll('.stop-item')].map(el => parseInt(el.dataset.id));
    fetch(window.WMS.baseUrl + '/routes/<?= (int)$route['id'] ?>/reorder', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-Csrf-Token': window.WMS?.csrfToken || '' },
      body: JSON.stringify({ order }),
    }).then(r => r.json()).then(d => {
      if (d.success) {
        list.querySelectorAll('.stop-item').forEach((el, i) => {
          el.querySelector('.w-7')?.textContent && (el.querySelector('.w-7').textContent = i + 1);
        });
      }
    });
  }

  document.getElementById('btn-optimize')?.addEventListener('click', () => {
    if (!confirm('Re-order stops for shortest route? This will apply immediately.')) return;
    fetch(window.WMS.baseUrl + '/routes/<?= (int)$route['id'] ?>/optimize', {
      method: 'POST',
      headers: { 'X-Csrf-Token': window.WMS?.csrfToken || '' },
    }).then(r => r.json()).then(d => {
      if (d.success) { window.WmsToast?.('success', 'Route optimized - ~' + d.estimated_distance_km + ' km'); setTimeout(() => location.reload(), 1200); }
      else window.WmsToast?.('error', 'Optimization failed.');
    });
  });
})();
</script>
