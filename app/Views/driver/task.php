<?php
/**
 * Driver PWA - single task / stop detail page.
 * Variables: $task, $driver, $locale, $tenant
 */
$status   = $task['status'];
$isDone   = in_array($status, ['completed','skipped','problem','missed'], true);
$currency = $tenant?->currencyCode() ?? 'KES';
$jobsPath = !empty($collector) ? '/collector/jobs' : '/driver/jobs';
?>
<div class="space-y-4">

  <!-- Breadcrumb back -->
  <a href="<?= e($jobsPath) ?>" class="text-sm text-brand-800 flex items-center gap-1">
    <span aria-hidden="true">←</span> Back to jobs
  </a>

  <!-- Location card -->
  <div class="card space-y-2">
    <h2 class="font-bold text-base"><?= e($task['customer_name'] ?? 'Stop') ?></h2>
    <?php if ($task['building_name'] || $task['plot_number']): ?>
      <p class="text-sm text-muted"><?= e($task['building_name'] ?? $task['plot_number']) ?></p>
    <?php endif; ?>
    <?php if ($task['landmark']): ?>
      <p class="text-sm italic text-muted"><?= e($task['landmark']) ?></p>
    <?php endif; ?>
    <?php if ($task['gate_notes']): ?>
      <p class="text-sm panel-tint px-2 py-1 rounded text-brand-800"><?= ui_icon('lock') ?> <?= e($task['gate_notes']) ?></p>
    <?php endif; ?>
    <?php if ($task['plus_code']): ?>
      <p class="font-mono text-xs text-muted"><?= ui_icon('pin') ?> <?= e($task['plus_code']) ?></p>
    <?php endif; ?>

    <!-- Tap-to-call caretaker -->
    <?php if ($task['caretaker_phone']): ?>
      <a href="tel:<?= e($task['caretaker_phone']) ?>"
         class="btn-primary w-full justify-center text-sm mt-2">
        <?= ui_icon('phone') ?> Call <?= e($task['caretaker_name'] ?? 'Caretaker') ?>
      </a>
    <?php endif; ?>
    <?php if ($task['customer_phone'] && $task['customer_phone'] !== $task['caretaker_phone']): ?>
      <a href="tel:<?= e($task['customer_phone']) ?>"
         class="btn-secondary w-full justify-center text-sm">
        <?= ui_icon('phone') ?> Call Customer
      </a>
    <?php endif; ?>
  </div>

  <!-- Map link (lazy loaded) -->
  <?php if ($task['lat'] && $task['lng']): ?>
  <a href="https://www.openstreetmap.org/?mlat=<?= e($task['lat']) ?>&mlon=<?= e($task['lng']) ?>&zoom=17"
     target="_blank" rel="noopener"
     class="btn-secondary w-full justify-center text-sm">
    <?= ui_icon('map') ?> Open in Map
  </a>
  <?php endif; ?>

  <?php if ($isDone): ?>
    <!-- Already actioned -->
    <div class="panel-tint text-sm text-center py-4">
      <p class="font-semibold">
        <?= ui_icon($status === 'completed' ? 'check' : ($status === 'skipped' ? 'forward' : 'alert')) ?>
        <?= $status === 'completed' ? 'Collected' : ($status === 'skipped' ? 'Skipped' : ($status === 'missed' ? 'Missed' : 'Problem reported')) ?>
      </p>
      <?php if ($status === 'skipped' && $task['skip_reason']): ?>
        <p class="text-muted mt-1">Reason: <?= e($task['skip_reason']) ?></p>
      <?php endif; ?>
    </div>
  <?php else: ?>

  <?php if ($status === 'pending'): ?>
    <form method="POST" action="/driver/tasks/<?= (int)$task['id'] ?>/start" class="card space-y-2">
      <?= csrf_field() ?>
      <p class="text-sm text-muted">Let the customer know you are heading to this collection.</p>
      <button type="submit" class="btn-primary w-full justify-center"><?= t('common.auto.on_my_way') ?></button>
    </form>
  <?php elseif ($status === 'in_progress'): ?>
    <div class="panel-tint text-sm text-center py-3">On the way — customer notified.</div>
  <?php endif; ?>

  <!-- ── Action forms ─────────────────────────────────────────────── -->

  <!-- COLLECTED -->
  <details class="card" id="form-collected">
    <summary class="font-semibold text-brand-800 cursor-pointer py-1 list-none flex items-center gap-2">
      <span class="w-8 h-8 rounded-sm bg-brand-800 text-white flex items-center justify-center text-sm flex-shrink-0"><?= ui_icon('check') ?></span>
      Collected
    </summary>
    <form method="POST" action="/driver/tasks/<?= (int)$task['id'] ?>/complete"
          enctype="multipart/form-data" class="mt-4 space-y-3" id="form-complete"
          data-offline-type="complete" data-task-id="<?= (int)$task['id'] ?>">
      <?= csrf_field() ?>

      <!-- Weight / volume -->
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label for="weight_kg" class="form-label text-xs">Weight (kg)</label>
          <input type="number" id="weight_kg" name="weight_kg" min="0" step="0.1"
                 class="form-input" inputmode="decimal" placeholder="0.0">
        </div>
        <div>
          <label for="volume_l" class="form-label text-xs">Volume (L)</label>
          <input type="number" id="volume_l" name="volume_l" min="0" step="1"
                 class="form-input" inputmode="numeric" placeholder="0">
        </div>
        <div>
          <label for="bag_count" class="form-label text-xs">Bags</label>
          <input type="number" id="bag_count" name="bag_count" min="0" step="1"
                 class="form-input" inputmode="numeric" placeholder="0">
        </div>
        <div>
          <label for="sorting_quality" class="form-label text-xs"><?= t('common.auto.sorting_quality') ?></label>
          <select id="sorting_quality" name="sorting_quality" class="form-input">
            <option value="not_checked"><?= t('common.auto.not_checked') ?></option>
            <option value="good">Good</option>
            <option value="fair">Fair</option>
            <option value="poor">Poor</option>
          </select>
        </div>
      </div>

      <!-- GPS capture -->
      <button type="button" id="btn-gps" class="btn-secondary w-full text-sm justify-center">
        <?= ui_icon('pin') ?> Capture GPS location
      </button>
      <input type="hidden" id="field_lat" name="lat">
      <input type="hidden" id="field_lng" name="lng">
      <p id="gps-status" class="text-xs text-muted text-center" aria-live="polite"></p>

      <!-- Photo proof -->
      <div>
        <label for="photo_proof" class="form-label text-xs">Photo proof (optional)</label>
        <input type="file" id="photo_proof" name="photo" accept="image/*" capture="environment"
               class="form-input">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label for="proof_role" class="form-label text-xs"><?= t('common.auto.pickup_confirmed_by') ?></label>
          <select id="proof_role" name="proof_confirmed_role" class="form-input">
            <option value="not_present"><?= t('common.auto.no_one_present') ?></option>
            <option value="customer">Customer</option>
            <option value="caretaker"><?= t('common.auto.caretaker') ?></option>
            <option value="site_manager"><?= t('common.auto.site_manager') ?></option>
            <option value="other">Other</option>
          </select>
        </div>
        <div>
          <label for="proof_name" class="form-label text-xs"><?= t('common.auto.confirming_person') ?></label>
          <input type="text" id="proof_name" name="proof_confirmed_by" maxlength="150" class="form-input" autocomplete="name">
        </div>
      </div>

      <div>
        <label for="notes_c" class="form-label text-xs">Notes</label>
        <textarea id="notes_c" name="notes" rows="2" class="form-input"></textarea>
      </div>

      <button type="submit" class="btn-primary w-full justify-center">
        <?= ui_icon('check') ?> Confirm Collected
      </button>
    </form>
  </details>

  <!-- SKIPPED (mandatory reason) -->
  <details class="card">
    <summary class="font-semibold text-amber-700 cursor-pointer py-1 list-none flex items-center gap-2">
      <span class="w-8 h-8 rounded-sm bg-amber-500 text-white flex items-center justify-center text-sm flex-shrink-0"><?= ui_icon('forward') ?></span>
      Skip this stop
    </summary>
    <form method="POST" action="/driver/tasks/<?= (int)$task['id'] ?>/skip"
          class="mt-4 space-y-3"
          data-offline-type="skip" data-task-id="<?= (int)$task['id'] ?>">
      <?= csrf_field() ?>
      <div>
        <label for="skip_reason" class="form-label text-xs">Reason for skipping *
          <span class="text-red-600 text-xs">(required)</span>
        </label>
        <select id="skip_reason" name="reason" class="form-input" required>
          <option value="">- Select reason -</option>
          <option value="no_waste">No waste / already collected</option>
          <option value="access_denied"><?= t('common.auto.access_denied') ?></option>
          <option value="customer_not_home"><?= t('common.auto.customer_not_home') ?></option>
          <option value="wrong_address"><?= t('common.auto.wrong_address') ?></option>
          <option value="unsafe_conditions"><?= t('common.auto.unsafe_conditions') ?></option>
          <option value="other">Other (add note)</option>
        </select>
      </div>
      <div>
        <label for="skip_notes" class="form-label text-xs"><?= t('common.auto.additional_notes') ?></label>
        <textarea id="skip_notes" name="notes" rows="2" class="form-input"></textarea>
      </div>
      <button type="submit" class="btn-secondary w-full justify-center border-amber-500 text-amber-700">
        <?= ui_icon('forward') ?> Confirm Skip
      </button>
    </form>
  </details>

  <!-- PROBLEM -->
  <details class="card">
    <summary class="font-semibold text-red-600 cursor-pointer py-1 list-none flex items-center gap-2">
      <span class="w-8 h-8 rounded-sm bg-red-600 text-white flex items-center justify-center text-sm flex-shrink-0"><?= ui_icon('alert') ?></span>
      Report problem
    </summary>
    <form method="POST" action="/driver/tasks/<?= (int)$task['id'] ?>/problem"
          enctype="multipart/form-data" class="mt-4 space-y-3"
          data-offline-type="problem" data-task-id="<?= (int)$task['id'] ?>">
      <?= csrf_field() ?>
      <div>
        <label for="prob_note" class="form-label text-xs">Problem description *</label>
        <textarea id="prob_note" name="note" rows="3" class="form-input" required></textarea>
      </div>
      <div>
        <label for="prob_photo" class="form-label text-xs">Photo</label>
        <input type="file" id="prob_photo" name="photo" accept="image/*" capture="environment"
               class="form-input">
      </div>
      <button type="submit" class="btn-danger w-full justify-center">
        <?= ui_icon('alert') ?> Report Problem
      </button>
    </form>
  </details>

  <?php endif; ?>

</div>

<script>
(function () {
  // GPS capture
  const btn = document.getElementById('btn-gps');
  const latF = document.getElementById('field_lat');
  const lngF = document.getElementById('field_lng');
  const st   = document.getElementById('gps-status');

  btn?.addEventListener('click', () => {
    if (!navigator.geolocation) { st.textContent = 'GPS not supported.'; return; }
    st.textContent = 'Getting location…';
    navigator.geolocation.getCurrentPosition(
      pos => {
        latF.value = pos.coords.latitude.toFixed(7);
        lngF.value = pos.coords.longitude.toFixed(7);
        st.textContent = `${latF.value}, ${lngF.value} (±${Math.round(pos.coords.accuracy)}m)`;
        btn.textContent = 'Location captured';
      },
      err => { st.textContent = `GPS error: ${err.message}`; },
      { enableHighAccuracy: true, timeout: 10000 }
    );
  });

  // Offline queue intercept - handled by pwa-offline.js
  // All forms with data-offline-type are intercepted when offline.
})();
</script>
