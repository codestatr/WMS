<?php
/**
 * Customer profile / detail view
 * Variables: $customer, $gate, $locale, $tenant
 */
$statusColors = ['active'=>'badge-success','pending'=>'badge-warning','suspended'=>'badge-danger','closed'=>'badge-neutral'];
$statusIcons  = ['active'=>'check','pending'=>'clock','suspended'=>'pause','closed'=>'close'];
?>
<div class="max-w-3xl space-y-6">

  <!-- Breadcrumb + actions -->
  <div class="flex items-start justify-between gap-4 flex-wrap">
    <div>
      <nav class="text-sm text-muted mb-1" aria-label="Breadcrumb">
        <a href="/customers" class="hover:text-primary"><?= te('nav.customers') ?></a>
        <span aria-hidden="true" class="mx-1">/</span>
        <span aria-current="page"><?= e($customer['name']) ?></span>
      </nav>
      <h2 class="text-xl font-bold text-brand-800"><?= e($customer['name']) ?></h2>
      <span class="badge <?= $statusColors[$customer['status']] ?? 'badge-neutral' ?> mt-1">
        <?= ui_icon($statusIcons[$customer['status']] ?? 'circle') ?>
        <?= te("status.{$customer['status']}") ?>
      </span>
    </div>
    <div class="flex gap-2">
      <?php if ($gate?->allows('customers.edit')): ?>
        <a href="/customers/<?= (int) $customer['id'] ?>/edit" class="btn-secondary text-sm">
          <?= te('action.edit') ?>
        </a>
      <?php endif; ?>
      <?php if ($gate?->allows('customers.delete')): ?>
        <form method="POST" action="/customers/<?= (int) $customer['id'] ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="_method" value="DELETE">
          <button type="submit" class="btn-danger text-sm"
                  data-confirm="<?= te('general.confirm_delete') ?>">
            <?= te('action.delete') ?>
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Detail card -->
  <div class="card">
    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div>
        <dt class="text-muted"><?= te('common.type') ?: 'Type' ?></dt>
        <dd class="font-medium"><?= e(ucfirst($customer['type'])) ?></dd>
      </div>
      <div>
        <dt class="text-muted"><?= te('auth.register.phone') ?></dt>
        <dd class="font-mono"><?= e($customer['phone'] ?? '-') ?></dd>
      </div>
      <div>
        <dt class="text-muted"><?= te('auth.register.email') ?></dt>
        <dd><?= e($customer['email'] ?? '-') ?></dd>
      </div>
      <div>
        <dt class="text-muted"><?= te('common.alt_phone') ?: 'Alt. Phone' ?></dt>
        <dd class="font-mono"><?= e($customer['alt_phone'] ?? '-') ?></dd>
      </div>
      <div>
        <dt class="text-muted"><?= te('common.tax_id') ?: 'Tax ID' ?></dt>
        <dd><?= e($customer['tax_id'] ?? '-') ?></dd>
      </div>
      <div>
        <dt class="text-muted"><?= te('common.language') ?: 'Language' ?></dt>
        <dd><?= e(strtoupper($customer['language'] ?? 'en')) ?></dd>
      </div>
      <div>
        <dt class="text-muted"><?= te('common.registered_via') ?: 'Registered via' ?></dt>
        <dd><?= e(ucfirst($customer['registered_via'] ?? 'web')) ?></dd>
      </div>
      <div>
        <dt class="text-muted"><?= te('datetime.today') ?: 'Created' ?></dt>
        <dd><?= e(substr($customer['created_at'] ?? '', 0, 10)) ?></dd>
      </div>
      <?php if ($customer['notes']): ?>
        <div class="col-span-2">
          <dt class="text-muted"><?= te('common.notes') ?: 'Notes' ?></dt>
          <dd class="whitespace-pre-wrap"><?= e($customer['notes']) ?></dd>
        </div>
      <?php endif; ?>
    </dl>
  </div>

  <!-- Customer portal access -->
  <section class="card space-y-4">
    <div>
      <h3 class="font-semibold">Customer portal access</h3>
      <p class="text-sm text-muted mt-1">Create a sign-in for this customer or set a new password on their existing account. Portal sign-in: <a class="text-primary underline" href="/portal/login">/portal/login</a>.</p>
    </div>
    <?php if (!empty($portalAccount)): ?>
      <p class="text-sm">Account linked: <strong><?= e($portalAccount['email']) ?></strong>
        <span class="badge <?= $portalAccount['status'] === 'active' ? 'badge-success' : 'badge-warning' ?> ml-2"><?= e(ucfirst($portalAccount['status'])) ?></span>
      </p>
    <?php else: ?>
      <p class="text-sm text-muted">No portal account is linked yet.</p>
    <?php endif; ?>
    <?php if ($gate?->allows('customers.edit')): ?>
      <form method="POST" action="/customers/<?= (int) $customer['id'] ?>/portal-account" class="space-y-3 border-t border-surface pt-4">
        <?= csrf_field() ?>
        <div>
          <label for="portal-email" class="form-label text-xs">Portal email *</label>
          <input id="portal-email" type="email" name="email" class="form-input" maxlength="254" value="<?= e($portalAccount['email'] ?? $customer['email'] ?? '') ?>" required autocomplete="email">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="portal-password" class="form-label text-xs"> <?= !empty($portalAccount) ? 'New password' : 'Password' ?> *</label>
            <input id="portal-password" type="password" name="password" class="form-input" required autocomplete="new-password">
          </div>
          <div>
            <label for="portal-password-confirmation" class="form-label text-xs">Confirm password *</label>
            <input id="portal-password-confirmation" type="password" name="password_confirmation" class="form-input" required autocomplete="new-password">
          </div>
        </div>
        <p class="text-xs text-muted">Use the password rules shown by the system, then give the customer their sign-in details directly.</p>
        <button type="submit" class="btn-primary text-sm"><?= !empty($portalAccount) ? 'Save portal password' : 'Create portal account' ?></button>
      </form>
    <?php endif; ?>
  </section>

  <!-- Service locations -->
  <section class="card space-y-4">
    <div>
      <h3 class="font-semibold">Service locations</h3>
      <p class="text-sm text-muted mt-1">Collection addresses for this customer. Saved locations can be assigned to route stops.</p>
    </div>
    <?php if (!empty($locations)): ?>
      <ul class="divide-y divide-surface border-y border-surface">
        <?php foreach ($locations as $location): ?>
          <li class="py-3">
            <p class="font-medium text-sm"><?= e($location['label'] ?: 'Location') ?></p>
            <?php if (!empty($location['notes'])): ?><p class="text-sm text-muted mt-1"><?= e($location['notes']) ?></p><?php endif; ?>
            <?php if (!empty($location['plus_code'])): ?><p class="font-mono text-xs text-muted mt-1"><?= e($location['plus_code']) ?></p><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="text-sm text-muted">No service locations yet.</p>
    <?php endif; ?>

    <?php if ($gate?->allows('customers.edit')): ?>
      <form method="POST" action="/customers/<?= (int) $customer['id'] ?>/locations" class="space-y-3 border-t border-surface pt-4">
        <?= csrf_field() ?>
        <h4 class="text-sm font-semibold">Add a location</h4>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="location-label" class="form-label text-xs">Location name *</label>
            <input id="location-label" name="label" class="form-input" maxlength="150" placeholder="Home, shop, office" required>
          </div>
          <div>
            <label for="location-plus-code" class="form-label text-xs">Plus Code (optional)</label>
            <input id="location-plus-code" name="plus_code" class="form-input" maxlength="20" placeholder="e.g. 6GCR...">
          </div>
          <div class="sm:col-span-2">
            <label for="location-address" class="form-label text-xs">Address or landmark</label>
            <textarea id="location-address" name="notes" class="form-input" rows="2" placeholder="Estate, street, building, landmark"></textarea>
          </div>
        </div>
        <button type="submit" class="btn-primary text-sm">Save location</button>
      </form>
    <?php endif; ?>
  </section>

  <!-- Quick links panel -->
  <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
    <?php $quickLinks = [
      ['/properties?q=' . rawurlencode((string) $customer['name']), 'home', te('nav.properties')],
      ['/customers/' . (int) $customer['id'] . '/subscriptions', 'clipboard', te('nav.schedules')],
      ['/customers/' . (int) $customer['id'] . '/invoices', 'file', te('nav.invoices')],
      ['/customers/' . (int) $customer['id'] . '/tickets', 'ticket', te('nav.support')],
    ]; ?>
    <?php foreach ($quickLinks as [$href, $icon, $label]): ?>
      <a href="<?= e($href) ?>" class="panel-tint flex flex-col items-center gap-1 py-4 text-sm font-medium
               text-brand-800 hover:bg-brand-100 rounded-lg transition-colors">
        <?= ui_icon($icon, 'ui-icon text-2xl') ?>
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

</div>
