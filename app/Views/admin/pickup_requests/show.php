<?php
$statusColors = ['requested'=>'badge-warning','quoted'=>'badge-info','approved'=>'badge-info',
                 'scheduled'=>'badge-info','in_progress'=>'badge-warning','completed'=>'badge-success','cancelled'=>'badge-neutral'];
$currency = $tenant?->currencyCode() ?? 'KES';
?>
<div class="max-w-2xl space-y-6">

  <div class="flex items-start justify-between gap-4 flex-wrap">
    <div>
      <nav class="text-sm text-muted mb-1">
        <a href="/pickup-requests" class="hover:text-primary"><?= t('common.auto.pickup_requests') ?></a> /
        <span>#<?= (int)$request['id'] ?></span>
      </nav>
      <h2 class="text-xl font-bold text-brand-800">
        <?= e(ucwords(str_replace('_',' ',$request['type']))) ?> Request
      </h2>
      <span class="badge <?= $statusColors[$request['status']] ?? 'badge-neutral' ?> mt-1">
        <?= e(ucfirst(str_replace('_',' ',$request['status']))) ?>
      </span>
    </div>
  </div>

  <?php if (!empty($assignment)): ?>
    <div class="card">
      <h3 class="font-semibold mb-2"><?= t('common.auto.collection_assignment') ?></h3>
      <p class="text-sm">Task #<?= (int)$assignment['task_id'] ?> · Driver: <strong><?= e($assignment['driver_name'] ?? 'Unassigned') ?></strong> · Collector: <strong><?= e($assignment['collector_name'] ?? 'Unassigned') ?></strong></p>
    </div>
  <?php endif; ?>

  <!-- Details -->
  <div class="card">
    <dl class="grid grid-cols-2 gap-x-8 gap-y-3 text-sm">
      <?php foreach ([
        ['Customer',     e($request['customer_name'] ?? '-')],
        ['Phone',        e($request['customer_phone'] ?? '-')],
        ['Type',         ucwords(str_replace('_',' ',$request['type']))],
        ['Preferred Date', substr($request['preferred_date']??'-',0,10)],
        ['Origin',       ucfirst($request['origin'])],
        ['Quote',        $request['quote_minor'] ? format_money((int)$request['quote_minor'],$currency) : '-'],
        ['Plus Code',    $request['plus_code']??'-'],
        ['Location',     e($request['location_label'] ?? '-')],
        ['Pickup Address', e($request['location_address'] ?? '-')],
        ['Created',      substr($request['created_at'],0,10)],
      ] as [$lbl,$val]):?>
        <div><dt class="text-muted"><?= $lbl ?></dt><dd class="font-medium"><?= $val ?></dd></div>
      <?php endforeach; ?>
      <?php if ($request['description']): ?>
        <div class="col-span-2">
          <dt class="text-muted"><?= t('common.auto.description') ?></dt>
          <dd class="whitespace-pre-wrap"><?= e($request['description']) ?></dd>
        </div>
      <?php endif; ?>
    </dl>

    <?php if ($request['photo_path']): ?>
      <div class="mt-4">
        <p class="text-sm text-muted mb-1">Photo</p>
        <a href="/storage/<?= e($request['photo_path']) ?>" target="_blank">
          <img src="/storage/<?= e($request['photo_path']) ?>"
               alt="Request photo" class="max-h-48 rounded border border-surface object-cover">
        </a>
      </div>
    <?php endif; ?>
  </div>

  <!-- Workflow actions -->
  <?php if (!empty($transitions) && $gate?->allows('pickups.manage')): ?>
    <div class="card space-y-4">
      <h3 class="font-semibold border-b border-surface pb-2">Actions</h3>

      <?php if (in_array('quoted', $transitions)): ?>
        <form method="POST" action="/pickup-requests/<?= (int)$request['id'] ?>/quote" class="space-y-3">
          <?= csrf_field() ?>
          <div>
            <label for="quote_minor" class="form-label text-sm">
              Quote Amount (<?= e($currency) ?> minor units)
            </label>
            <input type="number" id="quote_minor" name="quote_minor" min="0" step="1"
                   value="<?= e($request['quote_minor'] ?? '') ?>"
                   class="form-input w-48" required>
            <p class="text-xs text-muted mt-1">e.g. 50000 = <?= format_money(50000, $currency) ?></p>
          </div>
          <div>
            <label for="q_notes" class="form-label text-sm"><?= t('common.auto.notes_to_customer') ?></label>
            <textarea id="q_notes" name="notes" rows="2" class="form-input"></textarea>
          </div>
          <button type="submit" class="btn-primary text-sm"><?= ui_icon('message') ?> <?= t('common.auto.send_quote') ?></button>
        </form>
      <?php endif; ?>

      <?php if (in_array('approved', $transitions)): ?>
        <form method="POST" action="/pickup-requests/<?= (int)$request['id'] ?>/approve">
          <?= csrf_field() ?>
          <button type="submit" class="btn-primary text-sm"><?= ui_icon('check') ?> Approve</button>
        </form>
      <?php endif; ?>

      <?php if (in_array('scheduled', $transitions)): ?>
        <form method="POST" action="/pickup-requests/<?= (int)$request['id'] ?>/schedule" class="flex flex-wrap gap-3 items-end">
          <?= csrf_field() ?>
          <div class="w-full">
            <label for="sched_location" class="form-label text-xs"><?= t('common.auto.collection_location') ?></label>
            <select id="sched_location" name="service_location_id" class="form-input w-full">
              <option value=""><?= t('common.auto.choose_a_saved_location_or_enter_a_new_address_below') ?></option>
              <?php foreach (($locations ?? []) as $location): ?>
                <option value="<?= (int)$location['id'] ?>" <?= (int)($request['service_location_id'] ?? 0)===(int)$location['id']?'selected':'' ?>><?= e($location['label']) ?><?= $location['notes'] ? ' — ' . e($location['notes']) : '' ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="new_location_label" class="form-label text-xs">New location name (optional)</label>
            <input id="new_location_label" name="new_location_label" maxlength="150" placeholder="Home, shop, office" class="form-input">
          </div>
          <div class="min-w-64 flex-1">
            <label for="new_location_address" class="form-label text-xs"><?= t('common.auto.new_pickup_address') ?></label>
            <input id="new_location_address" name="new_location_address" maxlength="1000" placeholder="Estate, street, building, landmark" class="form-input w-full">
          </div>
          <div>
            <label for="sched_date" class="form-label text-xs"><?= t('common.auto.scheduled_date') ?></label>
            <input type="date" id="sched_date" name="scheduled_date"
                   value="<?= e($request['preferred_date'] ?? date('Y-m-d')) ?>" class="form-input">
          </div>
          <div>
            <label for="sched_driver" class="form-label text-xs">Assign Driver (optional)</label>
            <select id="sched_driver" name="driver_id" class="form-input">
              <option value=""><?= t('common.auto.unassigned') ?></option>
              <?php foreach (($drivers ?? []) as $driver): ?>
                <option value="<?= (int)$driver['id'] ?>"><?= e($driver['name']) ?><?= !empty($driver['user_phone']) ? ' — ' . e($driver['user_phone']) : '' ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="sched_collector" class="form-label text-xs">Assign Collector (optional)</label>
            <select id="sched_collector" name="collector_id" class="form-input">
              <option value=""><?= t('common.auto.unassigned') ?></option>
              <?php foreach (($collectors ?? []) as $collector): ?>
                <option value="<?= (int)$collector['id'] ?>"><?= e($collector['name']) ?><?= !empty($collector['phone']) ? ' — ' . e($collector['phone']) : '' ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn-primary text-sm"><?= ui_icon('calendar') ?> Schedule</button>
        </form>
      <?php endif; ?>

      <?php if (in_array('cancelled', $transitions)): ?>
        <form method="POST" action="/pickup-requests/<?= (int)$request['id'] ?>/cancel">
          <?= csrf_field() ?>
          <button type="submit" class="btn-danger text-sm"
                  data-confirm="Cancel this request?"><?= ui_icon('close') ?> Cancel</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>

</div>
