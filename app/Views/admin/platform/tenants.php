<?php /* Platform - all tenants */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/platform/dashboard" class="text-muted hover:text-base">← Platform</a>
    <h2 class="text-xl font-bold text-brand-800">All Tenants (<?= number_format($total) ?>)</h2>
  </div>

  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-40"><label class="form-label">Search</label>
      <input type="search" name="search" value="<?= e($search) ?>" class="form-input" placeholder="Name, slug, domain…"></div>
    <div><label class="form-label">Status</label>
      <select name="status" class="form-input">
        <option value="">All</option>
        <?php foreach (['active','trial','suspended','cancelled'] as $s): ?>
          <option value="<?= e($s) ?>" <?= $status===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div><label class="form-label">Type</label>
      <select name="type" class="form-input">
        <option value="">All</option>
        <?php foreach (['operator','county','platform'] as $t): ?>
          <option value="<?= e($t) ?>" <?= $type===$t?'selected':'' ?>><?= e(ucfirst($t)) ?></option>
        <?php endforeach; ?>
      </select></div>
    <button type="submit" class="btn-primary">Filter</button>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted">No tenants found.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr><th>Name</th><th>Slug</th><th>Type</th><th>Country</th><th class="text-center">Users</th><th class="text-center"><?= t('common.auto.customers') ?></th><th>Status</th><th>Plan</th><th>Created</th><th><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $t): ?>
            <tr>
              <td class="font-medium"><?= e($t['name']) ?></td>
              <td class="font-mono text-xs text-muted"><?= e($t['slug']) ?></td>
              <td><span class="badge badge-info text-xs"><?= e(ucfirst($t['type'])) ?></span></td>
              <td class="text-xs text-muted"><?= e($t['country']) ?></td>
              <td class="text-center text-sm"><?= number_format((int)$t['user_count']) ?></td>
              <td class="text-center text-sm"><?= number_format((int)$t['customer_count']) ?></td>
              <td>
                <span class="badge <?= match($t['status']) {
                  'active'=>'badge-success','trial'=>'badge-warning',
                  'suspended'=>'badge-danger',default=>'badge-neutral'} ?> text-xs">
                  <?= e(ucfirst($t['status'])) ?>
                </span>
              </td>
              <td class="text-xs text-muted"><?= e($t['plan']) ?></td>
              <td class="text-xs text-muted"><?= e(substr($t['created_at'],0,10)) ?></td>
              <td class="text-end">
                <div class="flex gap-2 justify-end">
                  <form method="POST" action="/platform/tenants/<?= (int)$t['id'] ?>/status" class="flex gap-1">
                    <?= csrf_field() ?>
                    <select name="status" class="form-input text-xs py-0.5 px-1">
                      <?php foreach (['active','trial','suspended','cancelled'] as $s): ?>
                        <option value="<?= $s ?>" <?= $t['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button class="btn-secondary text-xs py-0.5">Set</button>
                  </form>
                  <form method="POST" action="/platform/tenants/<?= (int)$t['id'] ?>/impersonate" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-link hover:underline"
                            data-confirm="Impersonate <?= e($t['name']) ?>?"><?= ui_icon('user') ?></button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex gap-1 justify-center flex-wrap">
          <?php for ($p=max(1,$page-2); $p<=min($last_page,$page+2); $p++): ?>
            <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&type=<?= urlencode($type) ?>"
               class="px-3 py-1 rounded border text-sm <?= $p===$page?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
