<?php
/**
 * Customer portal - pickup request form + status tracker
 * Uses portal layout (layouts/portal.php wraps this as $content)
 */
$errors = $errors ?? [];
$old    = $old    ?? [];
?>

<!-- ── New request form ───────────────────────────────────────────────── -->
<div class="max-w-lg mx-auto px-4 py-8 space-y-6">

  <h1 class="text-2xl font-bold text-brand-800">
    <?= te('nav.pickups') ?: 'Request a Pickup' ?>
  </h1>
  <p class="text-muted text-sm">
    Submit a request for bulky items, e-waste, garden clippings, or other special waste collections.
  </p>

  <?php foreach (\App\Core\Session::getFlash() as $type => $msgs): ?>
    <?php foreach ($msgs as $m): ?>
      <div class="panel-tint text-sm <?= $type === 'error' ? 'border-red-400 bg-red-50 text-red-800' : '' ?>"
           role="alert"><?= e($m) ?></div>
    <?php endforeach; ?>
  <?php endforeach; ?>

  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" action="/portal/pickup-request" enctype="multipart/form-data" novalidate
        class="card space-y-5">
    <?= csrf_field() ?>

    <!-- Type -->
    <div>
      <label for="pr_type" class="form-label">What do you need collected? *</label>
      <div class="grid grid-cols-2 gap-2 mt-1" role="radiogroup" aria-labelledby="pr_type">
        <?php
        $typeOpts = [
          ['bulky',        'sofa',  'Bulky Items'],
          ['e_waste',      'laptop',  'E-Waste'],
          ['garden',       'leaf',  'Garden Waste'],
          ['construction', 'brick',  'Construction Debris'],
          ['other',        'box',  'Other'],
        ];
        foreach ($typeOpts as [$val, $icon, $label]):
          $sel = ($old['type'] ?? '') === $val;
        ?>
          <label class="flex items-center gap-2 cursor-pointer border rounded-lg px-3 py-2 text-sm
                         <?= $sel ? 'bg-brand-50 border-brand-800 font-semibold' : 'border-surface hover:bg-surface-tint' ?>">
            <input type="radio" name="type" value="<?= e($val) ?>" <?= $sel ? 'checked' : '' ?>
                   class="sr-only" required>
            <?= ui_icon($icon, 'ui-icon text-xl') ?>
            <?= e($label) ?>
          </label>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($errors['type'])): ?><p class="form-error"><?= e($errors['type'][0]) ?></p><?php endif; ?>
    </div>

    <!-- Description -->
    <div>
      <label for="pr_desc" class="form-label"><?= t('common.auto.description') ?></label>
      <textarea id="pr_desc" name="description" rows="3" class="form-input"
                placeholder="Briefly describe what needs to be collected…"><?= e($old['description'] ?? '') ?></textarea>
    </div>

    <!-- Preferred date -->
    <div>
      <label for="pr_date" class="form-label"><?= t('common.auto.preferred_collection_date') ?></label>
      <input type="date" id="pr_date" name="preferred_date"
             value="<?= e($old['preferred_date'] ?? '') ?>"
             min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
             class="form-input">
    </div>

    <!-- Photo -->
    <div>
      <label for="pr_photo" class="form-label">
        Photo <span class="text-muted text-xs">(optional - helps us quote accurately)</span>
      </label>
      <input type="file" id="pr_photo" name="photo" accept="image/*"
             capture="environment" class="form-input">
    </div>

    <button type="submit" class="btn-primary w-full justify-center">
      Submit Request
    </button>
  </form>

  <!-- ── Status tracker for existing requests ───────────────────────────── -->
  <?php
  $existingRequests = [];
  if (!empty($user)) {
      $db = \App\Core\Database::getInstance();
      $customer = $db->selectOne(
          "SELECT id FROM customers WHERE user_id = ? AND tenant_id = ? LIMIT 1",
          [$user['id'], $tenant?->id()]
      );
      if ($customer) {
          $existingRequests = \App\Models\PickupRequestModel::forCustomer((int) $customer['id'], $tenant?->id() ?? 0);
      }
  }
  ?>
  <?php if (!empty($existingRequests)): ?>
    <div class="space-y-3 mt-8">
      <h2 class="text-lg font-semibold text-brand-800"><?= t('common.auto.my_requests') ?></h2>
      <?php
      $sc = ['requested'=>'badge-warning','quoted'=>'badge-info','approved'=>'badge-info',
             'scheduled'=>'badge-info','in_progress'=>'badge-warning','completed'=>'badge-success','cancelled'=>'badge-neutral'];
      $progressStep = ['requested'=>1,'quoted'=>2,'approved'=>3,'scheduled'=>4,'in_progress'=>5,'completed'=>6,'cancelled'=>0];
      $totalSteps   = 5;
      foreach ($existingRequests as $r):
        $step = $progressStep[$r['status']] ?? 0;
        $pct  = $step > 0 ? min(100, (int) round($step / $totalSteps * 100)) : 0;
      ?>
        <div class="card space-y-3">
          <div class="flex items-start justify-between">
            <div>
              <p class="font-semibold text-sm"><?= e(ucwords(str_replace('_',' ',$r['type']))) ?></p>
              <p class="text-xs text-muted"><?= e(substr($r['created_at'],0,10)) ?></p>
            </div>
            <span class="badge <?= $sc[$r['status']] ?? 'badge-neutral' ?> text-xs">
              <?= e(ucfirst(str_replace('_',' ',$r['status']))) ?>
            </span>
          </div>

          <?php if ($r['status'] !== 'cancelled'): ?>
            <!-- Progress bar -->
            <div>
              <div class="w-full bg-gray-200 rounded-sm h-1.5">
                <div class="h-1.5 rounded-sm bg-brand-600" style="width:<?= $pct ?>%"></div>
              </div>
              <div class="flex justify-between text-xs text-muted mt-1">
                <span><?= t('common.auto.requested') ?></span><span>Quoted</span><span>Approved</span><span><?= t('common.auto.scheduled') ?></span><span>Done</span>
              </div>
            </div>
          <?php endif; ?>

          <?php if ($r['quote_minor']): ?>
            <p class="text-sm">
              Quote: <strong class="text-brand-800"><?= format_money((int)$r['quote_minor'], $tenant?->currencyCode() ?? 'KES') ?></strong>
              <?php if ($r['status'] === 'quoted'): ?>
                <span class="text-muted ms-2">- contact us to approve</span>
              <?php endif; ?>
            </p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

</div>

<script>
// Radio card visual toggle
document.querySelectorAll('input[name="type"]').forEach(radio => {
  radio.addEventListener('change', () => {
    document.querySelectorAll('input[name="type"]').forEach(r => {
      const lbl = r.closest('label');
      if (!lbl) return;
      lbl.classList.toggle('bg-brand-50', r.checked);
      lbl.classList.toggle('border-brand-800', r.checked);
      lbl.classList.toggle('font-semibold', r.checked);
      lbl.classList.toggle('border-surface', !r.checked);
    });
  });
});
</script>
