<?php
$statusColors = [
    'requested'   => 'badge-warning',
    'quoted'      => 'badge-info',
    'approved'    => 'badge-info',
    'scheduled'   => 'badge-info',
    'in_progress' => 'badge-warning',
    'completed'   => 'badge-success',
    'cancelled'   => 'badge-neutral',
];
$statusIcons = [
    'requested'   => 'clipboard', 'quoted' => 'message', 'approved' => 'check',
    'scheduled'   => 'calendar', 'in_progress' => 'play', 'completed' => 'check', 'cancelled' => 'close',
];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.pickups') ?></h2>
    <?php if ($gate?->allows('pickups.manage')): ?>
      <form method="POST" action="/tasks/process-missed" class="inline">
        <?= csrf_field() ?>
        <button type="submit" class="btn-secondary text-sm"><?= ui_icon('refresh') ?> Create re-collections for missed</button>
      </form>
    <?php endif; ?>
  </div>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-40">
      <label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($filters['q'] ?? '') ?>" class="form-input">
    </div>
    <div>
      <label for="status" class="form-label">Status</label>
      <select id="status" name="status" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status'] ?? '') === $s ? 'selected' : '' ?>>
            <?= e(ucfirst(str_replace('_',' ',$s))) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="type" class="form-label">Type</label>
      <select id="type" name="type" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($types as $t): ?>
          <option value="<?= e($t) ?>" <?= ($filters['type'] ?? '') === $t ? 'selected' : '' ?>>
            <?= e(ucwords(str_replace('_',' ',$t))) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if (array_filter($filters)): ?><a href="/pickup-requests" class="btn-secondary"><?= te('action.cancel') ?></a><?php endif; ?>
  </form>

  <!-- Table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('clipboard', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th>#</th><th>Customer</th><th>Type</th>
            <th><?= t('common.auto.preferred_date') ?></th><th>Quote</th>
            <th>Origin</th><th>Status</th>
            <th><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['data'] as $pr): ?>
            <tr>
              <td class="text-sm text-muted"><?= (int)$pr['id'] ?></td>
              <td>
                <a href="/pickup-requests/<?= (int)$pr['id'] ?>" class="text-link hover:underline font-medium text-sm">
                  <?= e($pr['customer_name']) ?>
                </a>
                <?php if ($pr['plus_code']): ?>
                  <p class="font-mono text-xs text-muted"><?= e($pr['plus_code']) ?></p>
                <?php endif; ?>
              </td>
              <td class="text-sm"><?= e(ucwords(str_replace('_',' ',$pr['type']))) ?></td>
              <td class="text-sm"><?= e(substr($pr['preferred_date'] ?? '-', 0, 10)) ?></td>
              <td class="text-sm font-mono">
                <?= $pr['quote_minor'] ? format_money((int)$pr['quote_minor'], $pr['currency_code'] ?? $tenant?->currencyCode() ?? 'KES') : '-' ?>
              </td>
              <td class="text-xs"><span class="badge badge-neutral"><?= e(ucfirst($pr['origin'])) ?></span></td>
              <td>
                <span class="badge <?= $statusColors[$pr['status']] ?? 'badge-neutral' ?>">
                  <?= ui_icon($statusIcons[$pr['status']] ?? 'circle') ?>
                  <?= e(ucfirst(str_replace('_',' ',$pr['status']))) ?>
                </span>
              </td>
              <td class="text-end">
                <a href="/pickup-requests/<?= (int)$pr['id'] ?>" class="text-sm text-link hover:underline"><?= te('action.view') ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php if ($result['last_page'] > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span><?= te('pagination.showing', [':from'=>($result['page']-1)*$result['per_page']+1,':to'=>min($result['page']*$result['per_page'],$result['total']),':total'=>$result['total']]) ?></span>
          <div class="flex gap-1">
            <?php for ($p = max(1,$result['page']-2); $p <= min($result['last_page'],$result['page']+2); $p++): ?>
              <a href="?page=<?= $p ?>&status=<?= urlencode($filters['status']??'') ?>&type=<?= urlencode($filters['type']??'') ?>"
                 class="px-3 py-1 rounded border <?= $p===$result['page']?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>">
                <?= $p ?>
              </a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
