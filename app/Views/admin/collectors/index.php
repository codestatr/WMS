<?php
$statusColors = ['pending'=>'badge-warning','active'=>'badge-success','suspended'=>'badge-danger','inactive'=>'badge-neutral'];
$rows = $result['data'] ?? [];
$activeCount = count(array_filter($rows, static fn($c) => ($c['status'] ?? '') === 'active'));
$pendingCount = count(array_filter($rows, static fn($c) => ($c['status'] ?? '') === 'pending'));
$taskCount = array_sum(array_map(static fn($c) => (int)($c['tasks_completed_total'] ?? 0), $rows));
?>
<div class="space-y-6">
  <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-emerald-950 via-emerald-900 to-teal-800 p-6 text-white shadow-sm sm:p-8">
    <div class="absolute -right-10 -top-16 h-56 w-56 rounded-full border-[28px] border-white/5"></div>
    <div class="relative flex flex-wrap items-end justify-between gap-5">
      <div><p class="text-xs font-semibold uppercase tracking-[.2em] text-emerald-200">Field team · people</p>
        <h2 class="mt-2 text-3xl font-bold"><?= te('collectors.heading') ?></h2>
        <p class="mt-2 max-w-xl text-sm text-emerald-100">Manage collector accounts, review activity, and keep your field team ready for new assignments.</p>
      </div>
      <?php if ($gate?->allows('collectors.manage')): ?><a href="/collectors/create" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-emerald-900 shadow-sm hover:bg-emerald-50">＋ <?= te('collectors.add') ?></a><?php endif; ?>
    </div>
    <div class="relative mt-7 grid grid-cols-2 gap-3 sm:grid-cols-4">
      <?php foreach ([['All collectors',number_format((int)$result['total'])],['Active on team',$activeCount],['Awaiting review',$pendingCount],['Tasks completed',number_format($taskCount)]] as [$label,$value]): ?>
        <div class="rounded-xl border border-white/10 bg-white/10 px-4 py-3 backdrop-blur-sm"><p class="text-2xl font-bold"><?= e((string)$value) ?></p><p class="mt-1 text-xs text-emerald-100"><?= e($label) ?></p></div>
      <?php endforeach; ?>
    </div>
  </section>

  <form method="GET" class="card flex flex-wrap items-end gap-3 border border-surface shadow-sm">
    <div class="min-w-56 flex-1"><label class="form-label"><?= te('action.search') ?></label><input type="search" name="search" value="<?= e($filters['search']??'') ?>" class="form-input" placeholder="Search name or phone"></div>
    <div><label class="form-label"><?= te('common.status') ?></label><select name="status" class="form-input"><option value="">All statuses</option><?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?></select></div>
    <div><label class="form-label"><?= te('common.zone') ?></label><select name="zone_id" class="form-input"><option value=""><?= te('collectors.all_zones') ?></option><?php foreach ($zones as $z): ?><option value="<?= (int)$z['id'] ?>" <?= ($filters['zone_id']??'')===(string)$z['id']?'selected':'' ?>><?= e($z['name']) ?></option><?php endforeach; ?></select></div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if (array_filter($filters)): ?><a href="/collectors" class="btn-secondary"><?= te('action.clear') ?></a><?php endif; ?>
  </form>

  <div class="overflow-hidden rounded-2xl border border-surface bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-surface px-5 py-4"><div><h3 class="font-semibold text-brand-800">Collector directory</h3><p class="mt-0.5 text-xs text-muted">Accounts and current field activity</p></div><span class="rounded-full bg-surface-tint px-3 py-1 text-xs font-medium text-muted"><?= number_format((int)$result['total']) ?> total</span></div>
    <?php if (!$rows): ?><div class="p-12 text-center"><div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700"><?= ui_icon('users', 'ui-icon text-2xl') ?></div><p class="mt-3 font-semibold text-brand-800"><?= te('collectors.empty') ?></p><p class="mt-1 text-sm text-muted">Try another search or add a collector account.</p><?php if ($gate?->allows('collectors.manage')): ?><a href="/collectors/create" class="btn-primary mt-4 inline-flex"><?= te('collectors.add_first') ?></a><?php endif; ?></div>
    <?php else: ?><div class="overflow-x-auto"><table class="w-full min-w-[760px] text-left"><thead class="bg-surface-tint/70 text-[11px] uppercase tracking-wider text-muted"><tr><th class="px-5 py-3">Collector</th><th class="px-4 py-3">Zone</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Pending earnings</th><th class="px-4 py-3 text-right">Tasks done</th><th class="px-5 py-3 text-right">Account</th></tr></thead><tbody class="divide-y divide-surface">
      <?php foreach ($rows as $c): $initial = strtoupper(substr((string)($c['name'] ?? 'C'), 0, 1)); ?>
        <tr class="transition hover:bg-emerald-50/30"><td class="px-5 py-4"><div class="flex items-center gap-3"><div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 font-bold text-emerald-800"><?= e($initial) ?></div><div class="min-w-0"><a href="/collectors/<?= (int)$c['id'] ?>" class="font-semibold text-brand-800 hover:text-emerald-700"><?= e($c['name']) ?></a><p class="mt-0.5 text-xs text-muted"><?= e($c['phone']) ?></p></div></div></td><td class="px-4 py-4 text-sm text-muted"><?= e($c['zone_name'] ?? 'No zone assigned') ?></td><td class="px-4 py-4"><span class="badge <?= $statusColors[$c['status']] ?? 'badge-neutral' ?>"><?= e(ucfirst($c['status'])) ?></span></td><td class="px-4 py-4 text-right text-sm font-semibold"><?= format_money((int)$c['pending_earnings_minor'], $currency) ?></td><td class="px-4 py-4 text-right text-sm"><?= number_format((int)$c['tasks_completed_total']) ?></td><td class="px-5 py-4 text-right"><a href="/collectors/<?= (int)$c['id'] ?>" class="rounded-lg border border-surface px-3 py-2 text-xs font-semibold text-brand-800 hover:border-emerald-300 hover:bg-emerald-50"><?= te('action.view') ?> <span aria-hidden="true">→</span></a><?php if ($gate?->allows('collectors.manage') && $c['status']==='pending'): ?><form method="POST" action="/collectors/<?= (int)$c['id'] ?>/approve" class="inline ms-2"><?= csrf_field() ?><button type="submit" class="text-xs font-semibold text-emerald-700 hover:underline"><?= te('action.approve') ?></button></form><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
      <?php if ($result['last_page'] > 1): ?><div class="flex flex-wrap items-center justify-between gap-3 border-t border-surface px-5 py-4 text-sm text-muted"><span>Showing <?= ($result['page']-1)*$result['per_page']+1 ?>–<?= min($result['page']*$result['per_page'],$result['total']) ?> of <?= number_format($result['total']) ?></span><div class="flex gap-1"><?php for ($p=max(1,$result['page']-2); $p<=min($result['last_page'],$result['page']+2); $p++): ?><a href="?page=<?= $p ?>&<?= http_build_query(array_filter($filters)) ?>" class="rounded-lg border px-3 py-1.5 <?= $p===$result['page']?'border-emerald-800 bg-emerald-900 text-white':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a><?php endfor; ?></div></div><?php endif; ?>
    <?php endif; ?>
  </div>
</div>
