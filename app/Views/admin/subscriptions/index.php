<?php
$statusColors = ['active'=>'badge-success','paused'=>'badge-warning','cancelled'=>'badge-danger',
                 'expired'=>'badge-neutral','pending'=>'badge-warning'];
$statusIcons  = ['active'=>'check','paused'=>'pause','cancelled'=>'close','expired'=>'close','pending'=>'clock'];
$currency = $tenant?->currencyCode() ?? 'KES';
?>
<div class="max-w-4xl space-y-6">

  <div class="flex items-center gap-3 flex-wrap">
    <a href="/customers/<?= (int) $customer['id'] ?>" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>

  <!-- Current subscriptions -->
  <div class="card p-0">
    <div class="px-4 py-3 border-b border-surface flex items-center justify-between">
      <h3 class="font-semibold"><?= te('plans.subscriptions') ?: 'Subscriptions' ?></h3>
    </div>

    <?php if (empty($subscriptions)): ?>
      <p class="px-4 py-6 text-muted text-center"><?= te('general.no_results') ?></p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="table-brand">
          <thead>
            <tr>
              <th>Plan</th><th>Location</th><th>Billing</th>
              <th>Price</th><th><?= t('common.auto.next_billing') ?></th>
              <th><?= te('common.status') ?: 'Status' ?></th>
              <th><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($subscriptions as $sub): ?>
              <tr>
                <td class="font-medium"><?= e($sub['plan_name']) ?></td>
                <td class="text-sm"><?= e($sub['location_label'] ?? $sub['plus_code'] ?? '-') ?></td>
                <td class="text-sm"><?= e(ucfirst($sub['billing_cycle'])) ?></td>
                <td class="font-mono text-sm">
                  <?= format_money(
                    (int) ($sub['price_override_minor'] ?? $sub['plan_price_minor'] ?? 0),
                    $currency
                  ) ?>
                </td>
                <td class="text-sm"><?= e(substr($sub['next_billing'] ?? '-', 0, 10)) ?></td>
                <td>
                  <span class="badge <?= $statusColors[$sub['status']] ?? 'badge-neutral' ?>">
                    <?= ui_icon($statusIcons[$sub['status']] ?? 'circle') ?>
                    <?= te("status.{$sub['status']}") ?>
                  </span>
                </td>
                <td class="text-end whitespace-nowrap text-sm">
                  <?php if ($sub['status'] === 'active' && $gate?->allows('subscriptions.manage')): ?>
                    <!-- Change plan -->
                    <button type="button"
                            onclick="document.getElementById('change-plan-<?= $sub['id'] ?>').classList.toggle('hidden')"
                            class="text-link hover:underline me-2"><?= t('common.auto.change_plan') ?></button>
                    <!-- Pause -->
                    <button type="button"
                            onclick="document.getElementById('pause-<?= $sub['id'] ?>').classList.toggle('hidden')"
                            class="text-amber-700 hover:underline me-2">Pause</button>
                    <!-- Cancel -->
                    <form method="POST" action="/subscriptions/<?= $sub['id'] ?>/cancel" class="inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="reason" value="Customer request">
                      <button type="submit" class="text-red-600 hover:underline"
                              data-confirm="Cancel this subscription?">Cancel</button>
                    </form>
                  <?php elseif ($sub['status'] === 'paused' && $gate?->allows('subscriptions.manage')): ?>
                    <form method="POST" action="/subscriptions/<?= $sub['id'] ?>/resume" class="inline">
                      <?= csrf_field() ?><button type="submit" class="text-link hover:underline">Resume</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>

              <!-- Change plan inline row -->
              <tr id="change-plan-<?= $sub['id'] ?>" class="hidden bg-surface-tint">
                <td colspan="7" class="px-4 py-3">
                  <form method="POST" action="/subscriptions/<?= $sub['id'] ?>/change-plan"
                        class="flex flex-wrap gap-3 items-end">
                    <?= csrf_field() ?>
                    <div>
                      <label class="form-label text-xs">New Plan</label>
                      <select name="plan_id" class="form-input" required>
                        <?php foreach ($plans as $p): ?>
                          <option value="<?= (int) $p['id'] ?>" <?= $p['id'] == $sub['plan_id'] ? 'disabled' : '' ?>>
                            <?= e($p['name']) ?> - <?= format_money((int) $p['price_minor'], $currency) ?>/<?= e($p['billing_cycle']) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <button type="submit" class="btn-primary text-sm"><?= t('common.auto.confirm_change') ?></button>
                  </form>
                </td>
              </tr>

              <!-- Pause inline row -->
              <tr id="pause-<?= $sub['id'] ?>" class="hidden bg-surface-tint">
                <td colspan="7" class="px-4 py-3">
                  <form method="POST" action="/subscriptions/<?= $sub['id'] ?>/pause"
                        class="flex flex-wrap gap-3 items-end">
                    <?= csrf_field() ?>
                    <div>
                      <label class="form-label text-xs"><?= t('common.auto.pause_until') ?></label>
                      <input type="date" name="pause_until" class="form-input" required
                             min="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                    </div>
                    <button type="submit" class="btn-primary text-sm">Pause</button>
                  </form>
                </td>
              </tr>

            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- New subscription form -->
  <?php if ($gate?->allows('subscriptions.manage')): ?>
  <div class="card space-y-4">
    <h3 class="font-semibold border-b border-surface pb-2">+ <?= te('plans.subscribe') ?: 'New Subscription' ?></h3>
    <form method="POST" action="/customers/<?= (int) $customer['id'] ?>/subscriptions" novalidate>
      <?= csrf_field() ?>
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <div>
          <label for="plan_id" class="form-label">Plan *</label>
          <select id="plan_id" name="plan_id" class="form-input" required>
            <option value="">- Select Plan -</option>
            <?php foreach ($plans as $p): ?>
              <option value="<?= (int) $p['id'] ?>">
                <?= e($p['name']) ?> - <?= format_money((int) $p['price_minor'], $currency) ?>/<?= e($p['billing_cycle']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="service_location_id" class="form-label"><?= t('common.auto.service_location') ?></label>
          <select id="service_location_id" name="service_location_id" class="form-input">
            <option value="">- Select Location -</option>
            <?php foreach ($locations as $loc): ?>
              <option value="<?= (int) $loc['id'] ?>">
                <?= e($loc['label'] ?? $loc['plus_code'] ?? 'Location #' . $loc['id']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="start_date" class="form-label">Start Date *</label>
          <input type="date" id="start_date" name="start_date"
                 value="<?= date('Y-m-d') ?>" class="form-input" required>
        </div>
        <div>
          <label for="price_override_minor" class="form-label">
            Price Override (<?= e($currency) ?> minor units)
            <span class="text-muted text-xs">Optional</span>
          </label>
          <input type="number" id="price_override_minor" name="price_override_minor"
                 class="form-input" min="0" placeholder="Leave blank to use plan price">
        </div>
        <div>
          <label for="grace_days" class="form-label"><?= t('common.auto.grace_days') ?></label>
          <input type="number" id="grace_days" name="grace_days"
                 value="7" class="form-input" min="0" max="60">
        </div>
      </div>
      <button type="submit" class="btn-primary mt-4"><?= te('plans.subscribe') ?: 'Subscribe' ?></button>
    </form>
  </div>
  <?php endif; ?>

</div>
