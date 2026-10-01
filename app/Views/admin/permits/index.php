<?php
$statusColors = ['active'=>'badge-success','expired'=>'badge-danger','suspended'=>'badge-warning','pending'=>'badge-neutral'];
$today = date('Y-m-d');
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800">Permits &amp; Licences</h2>
    <?php if ($gate?->allows('permits.manage')): ?>
      <a href="/permits/create" class="btn-primary">+ Add Permit</a>
    <?php endif; ?>
  </div>

  <!-- Alert strip -->
  <?php if ((int)($alertCounts['expired_count'] ?? 0) > 0 || (int)($alertCounts['expiring_30'] ?? 0) > 0): ?>
    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 flex flex-wrap gap-4 text-sm">
      <?php if ((int)$alertCounts['expired_count'] > 0): ?>
        <span class="text-red-700 font-medium"><?= (int)$alertCounts['expired_count'] ?> permit(s) EXPIRED</span>
      <?php endif; ?>
      <?php if ((int)$alertCounts['expiring_30'] > 0): ?>
        <span class="text-orange-700"><?= (int)$alertCounts['expiring_30'] ?> expiring within 30 days</span>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label class="form-label">Type</label>
      <select name="type" class="form-input">
        <option value="">All types</option>
        <?php foreach ($permitTypes as $t): ?>
          <option value="<?= e($t) ?>" <?= ($filters['type']??'')===$t?'selected':'' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label">Status</label>
      <select name="status" class="form-input">
        <option value="">All statuses</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label">Expiry window</label>
      <select name="expiry_window" class="form-input">
        <option value="">Any</option>
        <option value="expired"  <?= ($filters['expiry_window']??'')==='expired' ?'selected':'' ?>>Expired</option>
        <option value="30days"   <?= ($filters['expiry_window']??'')==='30days'  ?'selected':'' ?>>Next 30 days</option>
        <option value="60days"   <?= ($filters['expiry_window']??'')==='60days'  ?'selected':'' ?>>Next 60 days</option>
        <option value="90days"   <?= ($filters['expiry_window']??'')==='90days'  ?'selected':'' ?>>Next 90 days</option>
      </select>
    </div>
    <button type="submit" class="btn-primary">Filter</button>
    <?php if (array_filter($filters)): ?><a href="/permits" class="btn-secondary">Clear</a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted">
        <span class="text-4xl" aria-hidden="true"><svg class="w-10 h-10 mx-auto text-muted" viewBox="0 0 24 24"><path d="M7 3h7l4 4v14H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm7 1v4h4M9 13h6m-6 4h6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        <p class="mt-2">No permits found.</p>
        <?php if ($gate?->allows('permits.manage')): ?><a href="/permits/create" class="btn-primary mt-4 inline-block">Add First Permit</a><?php endif; ?>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr><th>Type</th><th>Number</th><th>Holder</th><th>Issuing Authority</th><th>Expires</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $p): ?>
            <?php
            $daysLeft = (new DateTime($today))->diff(new DateTime($p['expiry_date']))->days * ((new DateTime($today)) > (new DateTime($p['expiry_date'])) ? -1 : 1);
            $expiryClass = $daysLeft < 0 ? 'text-red-600 font-bold' : ($daysLeft <= 30 ? 'text-orange-600 font-medium' : 'text-muted');
            ?>
            <tr>
              <td class="font-medium text-sm"><?= e($p['permit_type']) ?></td>
              <td class="font-mono text-sm"><a href="/permits/<?= (int)$p['id'] ?>" class="text-link hover:underline"><?= e($p['permit_number']) ?></a></td>
              <td class="text-sm"><?= e($p['holder_name'] ?? '-') ?></td>
              <td class="text-xs text-muted"><?= e($p['issuing_authority'] ?? '-') ?></td>
              <td class="<?= $expiryClass ?> text-sm">
                <?= e(substr($p['expiry_date'],0,10)) ?>
                <?php if ($daysLeft < 0): ?> <span class="text-xs">(<?= abs($daysLeft) ?>d ago)</span>
                <?php elseif ($daysLeft <= 90): ?> <span class="text-xs">(<?= $daysLeft ?>d)</span>
                <?php endif; ?>
              </td>
              <td><span class="badge <?= $statusColors[$p['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst($p['status'])) ?></span></td>
              <td class="text-end">
                <a href="/permits/<?= (int)$p['id'] ?>" class="text-xs text-link hover:underline">View</a>
                <?php if ($gate?->allows('permits.manage')): ?>
                  <a href="/permits/<?= (int)$p['id'] ?>/edit" class="text-xs text-link hover:underline ms-2">Edit</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span>Page <?= $page ?> of <?= $last_page ?></span>
          <div class="flex gap-1">
            <?php for ($p = max(1,$page-2); $p <= min($last_page,$page+2); $p++): ?>
              <a href="?page=<?= $p ?>" class="px-3 py-1 rounded border <?= $p===$page?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
