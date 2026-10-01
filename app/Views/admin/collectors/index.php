<?php
$statusColors = ['pending'=>'badge-warning','active'=>'badge-success','suspended'=>'badge-danger','inactive'=>'badge-neutral'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800">Collectors</h2>
    <?php if ($gate?->allows('collectors.manage')): ?>
      <a href="/collectors/create" class="btn-primary">+ Add Collector</a>
    <?php endif; ?>
  </div>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label class="form-label">Search</label>
      <input type="search" name="search" value="<?= e($filters['search']??'') ?>" class="form-input" placeholder="Name / phone…">
    </div>
    <div>
      <label class="form-label">Status</label>
      <select name="status" class="form-input">
        <option value="">All</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label">Zone</label>
      <select name="zone_id" class="form-input">
        <option value="">All zones</option>
        <?php foreach ($zones as $z): ?>
          <option value="<?= (int)$z['id'] ?>" <?= ($filters['zone_id']??'')===(string)$z['id']?'selected':'' ?>><?= e($z['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary">Filter</button>
    <?php if (array_filter($filters)): ?><a href="/collectors" class="btn-secondary">Clear</a><?php endif; ?>
  </form>

  <!-- Table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('users', 'ui-icon text-4xl') ?>
        <p class="mt-2">No collectors found.</p>
        <?php if ($gate?->allows('collectors.manage')): ?>
          <a href="/collectors/create" class="btn-primary mt-4 inline-block">Add First Collector</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th>Name</th>
            <th>Phone</th>
            <th>Zone</th>
            <th>Status</th>
            <th class="text-end">Pending Earnings</th>
            <th class="text-end">Tasks Done</th>
            <th><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($result['data'] as $c): ?>
            <tr>
              <td>
                <a href="/collectors/<?= (int)$c['id'] ?>" class="font-medium text-link hover:underline">
                  <?= e($c['name']) ?>
                </a>
              </td>
              <td class="font-mono text-sm"><?= e($c['phone']) ?></td>
              <td class="text-sm text-muted"><?= e($c['zone_name'] ?? '-') ?></td>
              <td>
                <span class="badge <?= $statusColors[$c['status']] ?? 'badge-neutral' ?>">
                  <?= e(ucfirst($c['status'])) ?>
                </span>
              </td>
              <td class="text-end text-sm font-medium">
                <?= format_money((int)$c['pending_earnings_minor'], $currency) ?>
              </td>
              <td class="text-end text-sm"><?= number_format((int)$c['tasks_completed_total']) ?></td>
              <td class="text-end">
                <a href="/collectors/<?= (int)$c['id'] ?>" class="text-sm text-link hover:underline">View</a>
                <?php if ($gate?->allows('collectors.manage') && $c['status']==='pending'): ?>
                  <form method="POST" action="/collectors/<?= (int)$c['id'] ?>/approve" class="inline ms-2">
                    <?= csrf_field() ?>
                    <button type="submit" class="text-sm text-green-700 hover:underline">Approve</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <!-- Pagination -->
      <?php if ($result['last_page'] > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span>Showing <?= ($result['page']-1)*$result['per_page']+1 ?>–<?= min($result['page']*$result['per_page'],$result['total']) ?> of <?= number_format($result['total']) ?></span>
          <div class="flex gap-1">
            <?php for ($p=max(1,$result['page']-2); $p<=min($result['last_page'],$result['page']+2); $p++): ?>
              <a href="?page=<?= $p ?>&<?= http_build_query(array_filter($filters)) ?>"
                 class="px-3 py-1 rounded border <?= $p===$result['page']?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
