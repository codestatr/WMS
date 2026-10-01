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
