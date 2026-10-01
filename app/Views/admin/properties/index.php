<?php /* Properties list */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between gap-4 flex-wrap">
    <h2 class="text-xl font-bold text-brand-800"><?= te('nav.properties') ?></h2>
    <?php if ($gate?->allows('properties.create')): ?>
      <a href="/properties/create" class="btn-primary text-sm">+ <?= te('action.create') ?></a>
    <?php endif; ?>
  </div>

  <form method="GET" action="/properties" class="card flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-48">
      <label for="q" class="form-label"><?= te('action.search') ?></label>
      <input type="search" id="q" name="q" value="<?= e($query) ?>"
             class="form-input" placeholder="<?= te('common.search_placeholder') ?: 'Plot, building, landmark, Plus Code…' ?>">
    </div>
    <div>
      <label for="billing_mode" class="form-label"><?= te('common.billing_mode') ?: 'Billing Mode' ?></label>
      <select id="billing_mode" name="billing_mode" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($billingModes as $m): ?>
          <option value="<?= e($m) ?>" <?= ($filters['billing_mode'] ?? '') === $m ? 'selected' : '' ?>>
            <?= e(ucwords(str_replace('_', ' ', $m))) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if ($query || array_filter($filters)): ?>
      <a href="/properties" class="btn-secondary"><?= te('action.cancel') ?></a>
    <?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('home', 'ui-icon text-4xl') ?>
        <p class="mt-2"><?= te('general.no_results') ?></p>
      </div>
    <?php else: ?>
      <table class="table-brand" aria-label="<?= te('nav.properties') ?>">
        <thead>
          <tr>
            <th><?= te('common.property') ?: 'Property' ?></th>
            <th><?= te('common.owner') ?: 'Owner/Landlord' ?></th>
            <th><?= te('common.estate') ?: 'Estate' ?></th>
            <th><?= te('common.units') ?: 'Units' ?></th>
            <th><?= te('common.billing_mode') ?: 'Billing' ?></th>
            <th><?= te('common.plus_code') ?: 'Plus Code' ?></th>
            <th><span class="sr-only"><?= te('common.actions') ?: 'Actions' ?></span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['data'] as $prop): ?>
            <tr>
              <td>
                <a href="/properties/<?= (int) $prop['id'] ?>" class="text-link hover:underline font-medium">
                  <?= e($prop['building_name'] ?? $prop['plot_number'] ?? '#' . $prop['id']) ?>
                </a>
                <?php if ($prop['landmark']): ?>
                  <p class="text-xs text-muted mt-0.5"><?= e(mb_strimwidth($prop['landmark'], 0, 50, '…')) ?></p>
                <?php endif; ?>
              </td>
              <td class="text-sm"><?= e($prop['owner_name'] ?? '-') ?></td>
              <td class="text-sm"><?= e($prop['estate_name'] ?? '-') ?></td>
              <td class="text-center"><?= (int) $prop['unit_count'] ?></td>
              <td class="text-sm"><?= e(ucwords(str_replace('_', ' ', $prop['billing_mode']))) ?></td>
              <td class="font-mono text-xs"><?= e($prop['plus_code'] ?? '-') ?></td>
              <td class="text-end whitespace-nowrap">
                <?php if ($gate?->allows('properties.edit')): ?>
                  <a href="/properties/<?= (int) $prop['id'] ?>/edit"
                     class="text-sm text-link hover:underline me-3"><?= te('action.edit') ?></a>
                <?php endif; ?>
                <?php if ($gate?->allows('properties.delete')): ?>
                  <form method="POST" action="/properties/<?= (int) $prop['id'] ?>" class="inline">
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

      <?php if ($result['last_page'] > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span><?= te('pagination.showing', [':from' => ($result['page']-1)*$result['per_page']+1,':to'=>min($result['page']*$result['per_page'],$result['total']),':total'=>$result['total']]) ?></span>
          <div class="flex gap-1">
            <?php for ($p = max(1,$result['page']-2); $p <= min($result['last_page'],$result['page']+2); $p++): ?>
              <a href="?page=<?= $p ?>&q=<?= urlencode($query) ?>"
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
