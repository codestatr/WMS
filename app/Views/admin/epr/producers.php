<?php $statusColors=['pending'=>'badge-warning','active'=>'badge-success','suspended'=>'badge-danger','deregistered'=>'badge-neutral']; ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3"><a href="/epr" class="text-muted hover:text-base">← EPR</a><h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.producers') ?></h2></div>
    <?php if ($gate?->allows('epr.manage')): ?><a href="/epr/producers/create" class="btn-primary">+ Register Producer</a><?php endif; ?>
  </div>
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div><label class="form-label">Search</label><input type="search" name="search" value="<?= e($filters['search']??'') ?>" class="form-input" placeholder="Name or reg. no."></div>
    <div><label class="form-label">Status</label>
      <select name="status" class="form-input">
        <option value="">All</option>
        <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
      </select></div>
    <button type="submit" class="btn-primary">Filter</button>
  </form>
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($result['data'])): ?><div class="p-10 text-center text-muted">No producers found.</div><?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Name</th><th>Reg. No.</th><th>Contact</th><th class="text-center">Reports</th><th>Status</th><th><span class="sr-only">View</span></th></tr></thead>
        <tbody>
          <?php foreach ($result['data'] as $p): ?>
            <tr>
              <td class="font-medium"><a href="/epr/producers/<?= (int)$p['id'] ?>" class="text-link hover:underline"><?= e($p['name']) ?></a></td>
              <td class="font-mono text-xs text-muted"><?= e($p['registration_number']??'-') ?></td>
              <td class="text-xs text-muted"><?= e($p['contact_email']??$p['contact_phone']??'-') ?></td>
              <td class="text-center text-sm"><?= (int)$p['report_count'] ?></td>
              <td><span class="badge <?= $statusColors[$p['status']]??'badge-neutral' ?> text-xs"><?= e(ucfirst($p['status'])) ?></span></td>
              <td class="text-end"><a href="/epr/producers/<?= (int)$p['id'] ?>" class="text-sm text-link hover:underline">View</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
