<?php
/**
 * Customers list view
 * Variables: $result, $query, $filters, $types, $statuses, $locale, $tenant, $gate
 */
$statusColors = [
    'active'    => 'badge-success',
    'pending'   => 'badge-warning',
    'suspended' => 'badge-danger',
    'closed'    => 'badge-neutral',
];
?>
<div class="space-y-4">

  <!-- Page header -->
  <div class="flex items-center justify-between gap-4 flex-wrap">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.customers') ?></h2>
    <div class="flex gap-2 flex-wrap">
      <?php if ($gate?->allows('customers.export')): ?>
        <a href="/customers/export" class="btn-secondary text-sm">
          ↓ <?= te('action.export') ?>
        </a>
      <?php endif; ?>
      <?php if ($gate?->allows('customers.create')): ?>
        <a href="/customers/import" class="btn-secondary text-sm">
          ↑ <?= te('action.import') ?>
        </a>
        <a href="/customers/create" class="btn-primary text-sm">
          + <?= te('action.create') ?>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Search + filters -->
  <form method="GET" action="/customers" class="card flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-48">
      <label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($query) ?>"
             class="form-input" placeholder="<?= te('common.search_placeholder') ?: 'Name, phone, email…' ?>">
    </div>
    <div>
      <label for="type" class="form-label"><?= te('common.type') ?: 'Type' ?></label>
      <select id="type" name="type" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($types as $t): ?>
          <option value="<?= e($t) ?>" <?= ($filters['type'] ?? '') === $t ? 'selected' : '' ?>>
            <?= e(ucfirst($t)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="status" class="form-label"><?= te('common.status') ?: 'Status' ?></label>
      <select id="status" name="status" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>>
            <?= te("status.{$s}") ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if ($query || array_filter($filters)): ?>
      <a href="/customers" class="btn-secondary"><?= te('action.cancel') ?></a>
    <?php endif; ?>
  </form>

  <!-- Table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('users', 'ui-icon text-4xl') ?>
        <p class="mt-2"><?= te('general.no_results') ?></p>
      </div>
    <?php else: ?>
      <table class="table-brand" aria-label="<?= te('nav.customers') ?>">
        <thead>
          <tr>
            <th scope="col"><?= te('common.name') ?: 'Name' ?></th>
            <th scope="col"><?= te('common.type') ?: 'Type' ?></th>
            <th scope="col"><?= te('common.phone') ?: 'Phone' ?></th>
            <th scope="col"><?= te('common.email') ?: 'Email' ?></th>
            <th scope="col"><?= te('common.subscriptions') ?: 'Subs' ?></th>
            <th scope="col"><?= te('common.status') ?: 'Status' ?></th>
            <th scope="col"><span class="sr-only"><?= te('common.actions') ?: 'Actions' ?></span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['data'] as $cust): ?>
            <tr>
              <td class="font-medium">
                <a href="/customers/<?= (int) $cust['id'] ?>" class="text-link hover:underline">
                  <?= e($cust['name']) ?>
                </a>
              </td>
              <td><?= e(ucfirst($cust['type'])) ?></td>
              <td class="text-sm font-mono"><?= e($cust['phone'] ?? '-') ?></td>
              <td class="text-sm"><?= e($cust['email'] ?? '-') ?></td>
              <td class="text-center"><?= (int) ($cust['active_subscriptions'] ?? 0) ?></td>
              <td>
                <span class="badge <?= $statusColors[$cust['status']] ?? 'badge-neutral' ?>">
                  <!-- Status icon (never colour alone) -->
                  <?= $cust['status'] === 'active' ? ui_icon('check') : ($cust['status'] === 'pending' ? ui_icon('clock') : ($cust['status'] === 'suspended' ? ui_icon('pause') : ($cust['status'] === 'closed' ? ui_icon('close') : ''))) ?>
                  <?= te("status.{$cust['status']}") ?>
                </span>
              </td>
              <td class="text-end whitespace-nowrap">
                <?php if ($gate?->allows('customers.edit')): ?>
                  <a href="/customers/<?= (int) $cust['id'] ?>/edit"
                     class="text-sm text-link hover:underline me-3"><?= te('action.edit') ?></a>
                <?php endif; ?>
                <?php if ($gate?->allows('customers.delete')): ?>
                  <form method="POST" action="/customers/<?= (int) $cust['id'] ?>" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_method" value="DELETE">
                    <button type="submit" class="text-sm text-red-600 hover:underline"
                            data-confirm="<?= te('general.confirm_delete') ?>">
                      <?= te('action.delete') ?>
                    </button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <!-- Pagination -->
      <?php if ($result['last_page'] > 1): ?>
        <div class="px-4 py-3 flex items-center justify-between text-sm text-muted border-t border-surface flex-wrap gap-2">
          <span>
            <?= te('pagination.showing', [
              ':from'  => ($result['page'] - 1) * $result['per_page'] + 1,
              ':to'    => min($result['page'] * $result['per_page'], $result['total']),
              ':total' => $result['total'],
            ]) ?>
          </span>
          <div class="flex gap-1">
            <?php for ($p = max(1, $result['page'] - 2); $p <= min($result['last_page'], $result['page'] + 2); $p++): ?>
              <a href="?page=<?= $p ?>&q=<?= urlencode($query) ?>&type=<?= urlencode($filters['type'] ?? '') ?>&status=<?= urlencode($filters['status'] ?? '') ?>"
                 class="px-3 py-1 rounded border <?= $p === $result['page'] ? 'bg-brand-800 text-white border-brand-800' : 'border-surface hover:bg-surface-tint' ?>">
                <?= $p ?>
              </a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

</div>
