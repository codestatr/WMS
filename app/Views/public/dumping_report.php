<?php /* Public illegal dumping report form */ ?>
<div class="max-w-xl space-y-6">
  <div>
    <h1 class="text-2xl font-bold text-brand-800"><?= te('public.report_dumping_title') ?></h1>
    <p class="text-sm text-gray-500 mt-1"><?= te('public.report_dumping_subtitle') ?></p>
  </div>

  <?php if ($done): ?>
    <!-- Success state -->
    <div class="rounded-xl border border-green-200 bg-green-50 p-8 text-center space-y-3">
      <?= ui_icon('check', 'ui-icon text-5xl') ?>
      <h2 class="text-lg font-semibold text-green-800"><?= te('public.report_submitted_title') ?></h2>
      <p class="text-sm text-green-700"><?= te('public.report_submitted_body') ?></p>
      <p class="font-mono text-sm text-green-900 bg-green-100 rounded px-3 py-1 inline-block">
        <?= te('public.reference') ?>: <?= e($reference ?? '') ?>
      </p>
      <div class="pt-2">
        <a href="/report-dumping" class="text-sm text-brand-800 underline"><?= te('public.report_another') ?></a>
      </div>
    </div>
  <?php else: ?>
    <!-- Form -->
    <?php if (!empty($errors['_global'])): ?>
      <div role="alert" class="rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-red-800 text-sm">
        <?= e($errors['_global'][0]) ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="/report-dumping" class="bg-white border border-gray-200 rounded-xl p-6 space-y-4" novalidate>
      <?= csrf_field() ?>

      <div>
        <label for="landmark" class="block text-sm font-medium text-gray-700 mb-1">
          <?= te('public.location_landmark') ?> <span class="text-red-500" aria-hidden="true">*</span>
        </label>
        <input type="text" id="landmark" name="landmark"
               value="<?= e($old['landmark'] ?? '') ?>"
               class="w-full rounded-lg border <?= !empty($errors['landmark']) ? 'border-red-500' : 'border-gray-300' ?> px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
               required placeholder="e.g. Near the market on Mombasa Road"
               aria-describedby="<?= !empty($errors['landmark']) ? 'landmark-error' : '' ?>">
        <?php if (!empty($errors['landmark'])): ?>
          <p id="landmark-error" class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['landmark'][0]) ?></p>
        <?php endif; ?>
      </div>

      <div>
        <label for="description" class="block text-sm font-medium text-gray-700 mb-1">
          <?= te('public.describe_dumping') ?> <span class="text-red-500" aria-hidden="true">*</span>
        </label>
        <textarea id="description" name="description" rows="4"
                  class="w-full rounded-lg border <?= !empty($errors['description']) ? 'border-red-500' : 'border-gray-300' ?> px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
                  required placeholder="Describe the type of waste and approximate quantity…"
                  aria-describedby="<?= !empty($errors['description']) ? 'desc-error' : '' ?>"><?= e($old['description'] ?? '') ?></textarea>
        <?php if (!empty($errors['description'])): ?>
          <p id="desc-error" class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['description'][0]) ?></p>
        <?php endif; ?>
      </div>

      <div>
        <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">
          <?= te('public.your_phone_optional') ?>
        </label>
        <input type="tel" id="phone" name="phone"
               value="<?= e($old['phone'] ?? '') ?>"
               class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
               placeholder="+254…">
        <p class="text-xs text-gray-400 mt-1"><?= te('public.phone_optional_note') ?></p>
      </div>

      <!-- Hidden GPS coords (filled by JS if available) -->
      <input type="hidden" name="lat" id="lat_input" value="">
      <input type="hidden" name="lng" id="lng_input" value="">

      <div id="gps_status" class="text-xs text-gray-400 hidden" aria-live="polite"></div>

      <button type="submit"
              class="w-full rounded-lg bg-brand-800 text-white font-semibold py-2.5 text-sm hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-800 focus:ring-offset-2">
        <?= te('public.submit_report') ?>
      </button>

      <p class="text-xs text-gray-400 text-center"><?= te('public.report_disclaimer') ?></p>
    </form>
  <?php endif; ?>
</div>

<script>
// Optionally attach GPS coordinates
if (navigator.geolocation) {
  const status = document.getElementById('gps_status');
  if (status) {
    status.classList.remove('hidden');
    status.textContent = 'Detecting your location…';
  }
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      document.getElementById('lat_input').value = pos.coords.latitude.toFixed(7);
      document.getElementById('lng_input').value = pos.coords.longitude.toFixed(7);
      if (status) status.textContent = 'Location attached (' + pos.coords.latitude.toFixed(4) + ', ' + pos.coords.longitude.toFixed(4) + ')';
    },
    () => {
      if (status) status.textContent = 'Location not available. Please describe the landmark above.';
    },
    { timeout: 8000 }
  );
}
</script>
