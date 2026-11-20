<?php
$statusColors = ['requested'=>'badge-warning','scheduled'=>'badge-info','completed'=>'badge-success','cancelled'=>'badge-neutral'];
?>
<div class="space-y-5">
  <h1 class="text-xl font-bold text-brand-800"><?= t('common.auto.pickup_requests') ?></h1>

  <!-- Request form -->
  <div class="bg-white rounded-md border border-gray-200 p-5 space-y-4">
    <h2 class="font-semibold text-sm"><?= t('common.auto.request_new_pickup') ?></h2>
    <form method="POST" action="/portal/pickups" class="space-y-4" novalidate>
      <?= csrf_field() ?>
      <div>
        <label for="type" class="block text-sm font-medium text-gray-700 mb-1">Waste Type *</label>
        <select id="type" name="type" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800">
          <?php foreach (['bulky'=>'Bulky Items','e_waste'=>'E-Waste (electronics)','garden'=>'Garden Waste','other'=>'Other','hazardous'=>'Hazardous (special handling)'] as $v=>$l): ?>
            <option value="<?= e($v) ?>" <?= ($old['type']??'other')===$v?'selected':'' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="space-y-3">
        <label for="pickup_service_location_id" class="block text-sm font-medium text-gray-700 mb-1"><?= t('common.auto.saved_collection_location') ?></label>
        <select id="pickup_service_location_id" name="service_location_id" class="w-full rounded-lg border <?= !empty($errors['service_location_id']) ? 'border-red-500' : 'border-gray-300' ?> px-3 py-2.5 text-sm">
          <option value=""><?= t('common.auto.enter_a_new_pickup_address_below') ?></option>
          <?php foreach (($locations ?? []) as $location): ?>
            <option value="<?= (int)$location['id'] ?>" <?= (int)($old['locationId'] ?? 0)===(int)$location['id']?'selected':'' ?>><?= e($location['label'] ?: 'Location ' . $location['id']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['service_location_id'])): ?><p class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['service_location_id'][0]) ?></p><?php endif; ?>
        <label for="pickup_location_label" class="block text-sm font-medium text-gray-700"><?= t('common.auto.new_location_name') ?><span class="font-normal text-gray-500">(e.g. Home)</span></label>
        <input id="pickup_location_label" name="location_label" maxlength="150" value="<?= e($old['locationLabel'] ?? '') ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm" placeholder="Home, shop, or office">
        <label for="pickup_location_address" class="block text-sm font-medium text-gray-700">Pickup address *</label>
        <textarea id="pickup_location_address" name="location_address" rows="2" maxlength="1000" class="w-full rounded-lg border <?= !empty($errors['location_address']) ? 'border-red-500' : 'border-gray-300' ?> px-3 py-2.5 text-sm" placeholder="Estate, street, building, nearby landmark"><?= e($old['locationAddress'] ?? '') ?></textarea>
        <?php if (!empty($errors['location_address'])): ?><p class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['location_address'][0]) ?></p><?php endif; ?>
      </div>
      <div>
        <label for="description" class="block text-sm font-medium text-gray-700 mb-1">Description *</label>
        <textarea id="description" name="description" rows="3"
                  class="w-full rounded-lg border <?= !empty($errors['description']) ? 'border-red-500' : 'border-gray-300' ?>
                         px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
                  required placeholder="Describe the items to be collected and approximate quantity…"><?= e($old['desc'] ?? '') ?></textarea>
        <?php if (!empty($errors['description'])): ?>
          <p class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['description'][0]) ?></p>
        <?php endif; ?>
      </div>
      <div>
        <label for="preferred_date" class="block text-sm font-medium text-gray-700 mb-1"><?= t('common.auto.preferred_date') ?></label>
        <input type="date" id="preferred_date" name="preferred_date"
               value="<?= e($old['prefDate'] ?? '') ?>"
               min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
               class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800">
        <?php if (!empty($errors['preferred_date'])): ?><p class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['preferred_date'][0]) ?></p><?php endif; ?>
      </div>
      <button type="submit"
              class="w-full rounded-lg bg-brand-800 text-white font-semibold py-2.5 text-sm hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-800">
        Submit Request
      </button>
    </form>
  </div>

  <div class="bg-white rounded-md border border-amber-200 p-5 space-y-4">
    <h2 class="font-semibold text-sm"><?= t('common.auto.report_a_missed_collection') ?></h2>
    <p class="text-sm text-gray-500">Tell us where and when your scheduled collection was missed. The team will review your report.</p>
    <form method="POST" action="/portal/pickups/missed" class="space-y-4" novalidate>
      <?= csrf_field() ?>
      <div>
        <label for="service_location_id" class="block text-sm font-medium text-gray-700 mb-1">Collection location *</label>
        <select id="service_location_id" name="service_location_id" required class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
          <option value=""><?= t('common.auto.choose_a_location') ?></option>
          <?php foreach (($locations ?? []) as $location): ?>
            <option value="<?= (int)$location['id'] ?>" <?= (int)($old['locationId'] ?? 0)===(int)$location['id']?'selected':'' ?>><?= e($location['label'] ?: 'Location ' . $location['id']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['service_location_id'])): ?><p class="text-red-600 text-xs mt-1"><?= e($errors['service_location_id'][0]) ?></p><?php endif; ?>
      </div>
      <div>
        <label for="missed_date" class="block text-sm font-medium text-gray-700 mb-1">Missed collection date *</label>
        <input type="date" id="missed_date" name="missed_date" max="<?= date('Y-m-d') ?>" required value="<?= e($old['missedDate'] ?? '') ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm">
        <?php if (!empty($errors['missed_date'])): ?><p class="text-red-600 text-xs mt-1"><?= e($errors['missed_date'][0]) ?></p><?php endif; ?>
      </div>
      <div>
        <label for="missed_description" class="block text-sm font-medium text-gray-700 mb-1">What was missed? *</label>
        <textarea id="missed_description" name="missed_description" rows="3" required class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm" placeholder="Add any details that can help the crew."><?= e($old['missedDescription'] ?? '') ?></textarea>
        <?php if (!empty($errors['missed_description'])): ?><p class="text-red-600 text-xs mt-1"><?= e($errors['missed_description'][0]) ?></p><?php endif; ?>
      </div>
      <button type="submit" class="w-full rounded-lg border border-brand-800 text-brand-800 font-semibold py-2.5 text-sm"><?= t('common.auto.submit_missed_collection_report') ?></button>
    </form>
  </div>

  <!-- Existing requests -->
  <?php if (!empty($requests)): ?>
    <h2 class="font-semibold text-sm text-gray-700"><?= t('common.auto.my_requests') ?></h2>
    <div class="bg-white rounded-md border border-gray-200 divide-y divide-gray-100">
      <?php foreach ($requests as $r): ?>
        <div class="flex items-center justify-between px-4 py-3">
          <div>
            <p class="text-sm font-medium"><?= e(ucfirst(str_replace('_',' ',$r['type']))) ?></p>
            <p class="text-xs text-gray-400">
              <?= e(date('d M Y', strtotime($r['created_at']))) ?>
              <?= $r['preferred_date'] ? ' · Preferred: ' . e(date('d M Y', strtotime($r['preferred_date']))) : '' ?>
            </p>
          </div>
          <div class="flex items-center gap-3 flex-shrink-0 ms-3">
            <span class="badge <?= $statusColors[$r['status']] ?? 'badge-neutral' ?> text-xs">
              <?= e(ucfirst($r['status'])) ?>
            </span>
            <?php if ($r['status'] === 'requested'): ?>
              <form method="POST" action="/portal/pickups/<?= (int)$r['id'] ?>/cancel" class="inline">
                <?= csrf_field() ?>
                <button class="text-xs text-red-500 hover:underline"
                        data-confirm="Cancel this request?">Cancel</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
