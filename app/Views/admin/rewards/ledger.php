<?php /* Admin: Rewards ledger */ ?>
<div class="space-y-4">
  <!-- Sub-nav -->
  <div class="flex items-center gap-4 text-sm flex-wrap">
    <h2 class="text-xl font-bold text-brand-800 me-4">Rewards</h2>
    <?php foreach (['/rewards/rules'=>'Rules','/rewards/catalogue'=>'Catalogue','/rewards/ledger'=>'Ledger','/rewards/redemptions'=>'Redemptions'] as $href=>$lbl): ?>
      <a href="<?= e($href) ?>" class="<?= str_starts_with($_SERVER['REQUEST_URI']??'',$href)?'font-semibold text-brand-800 border-b-2 border-brand-800':'text-muted hover:text-base' ?> pb-1"><?= e($lbl) ?></a>
    <?php endforeach; ?>
  </div>

  <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

    <!-- Top balances -->
    <div class="card">
      <h3 class="text-sm font-semibold mb-3"><?= t('common.auto.top_balances') ?></h3>
      <?php if (empty($topCustomers)): ?>
        <p class="text-xs text-muted">No data yet.</p>
      <?php else: ?>
        <ul class="space-y-2">
          <?php foreach ($topCustomers as $i => $c): ?>
            <li class="flex justify-between items-center text-sm">
              <span class="text-muted text-xs w-5"><?= $i+1 ?>.</span>
              <a href="/rewards/ledger?customer_id=<?= (int)$c['customer_id'] ?>" class="flex-1 text-link hover:underline truncate">
                <?= e($c['customer_name'] ?? '#'.$c['customer_id']) ?>
              </a>
              <span class="font-bold text-brand-800"><?= number_format((int)$c['balance']) ?> pts</span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <!-- Manual adjustment -->
    <?php if ($gate?->allows('rewards.manage')): ?>
      <div class="card md:col-span-2">
        <h3 class="text-sm font-semibold mb-3"><?= t('common.auto.manual_adjustment') ?></h3>
        <form method="POST" action="/rewards/adjust" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
          <?= csrf_field() ?>
          <div class="col-span-2">
            <label class="form-label text-xs"><?= t('common.auto.customer_id') ?></label>
            <input type="number" name="customer_id" class="form-input" required
                   value="<?= $customerId ?: '' ?>" placeholder="Customer ID">
          </div>
          <div>
            <label class="form-label text-xs">Points (negative = debit)</label>
            <input type="number" name="points" class="form-input" required placeholder="e.g. 50 or -20">
          </div>
          <div>
            <label class="form-label text-xs">Description *</label>
            <input type="text" name="description" class="form-input" required maxlength="255" placeholder="Reason">
          </div>
          <div class="col-span-2 md:col-span-4 flex justify-end">
            <button type="submit" class="btn-primary text-sm"
                    data-confirm="Apply this points adjustment?">Apply</button>
          </div>
        </form>
      </div>
    <?php endif; ?>
  </div>

  <!-- Filter by customer -->
  <form method="GET" class="flex gap-3 items-end">
    <div>
      <label class="form-label"><?= t('common.auto.filter_by_customer_id') ?></label>
      <input type="number" name="customer_id" value="<?= $customerId ?: '' ?>" class="form-input w-40" placeholder="All">
    </div>
    <button type="submit" class="btn-secondary">Filter</button>
    <?php if ($customerId): ?><a href="/rewards/ledger" class="btn-secondary">Clear</a><?php endif; ?>
  </form>

  <!-- Ledger table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted">No entries.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Date</th><th>Customer</th><th>Rule / Source</th><th>Type</th><th class="text-end">Points</th><th>Ref</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td class="text-xs text-muted"><?= e(substr($row['created_at'],0,16)) ?></td>
              <td class="text-sm"><?= e($row['customer_name'] ?? '#'.$row['customer_id']) ?></td>
              <td class="text-xs text-muted"><?= e($row['rule_name'] ?? $row['description'] ?? '-') ?></td>
              <td>
                <span class="badge <?= $row['type']==='credit'?'badge-success':'badge-danger' ?> text-xs">
                  <?= e(ucfirst($row['type'])) ?>
                </span>
              </td>
              <td class="text-end font-bold <?= $row['type']==='credit'?'text-green-700':'text-red-600' ?>">
                <?= $row['type']==='credit'?'+':'-' ?><?= number_format((int)$row['points']) ?>
              </td>
              <td class="text-xs text-muted font-mono"><?= e($row['reference_type'] ?? '') ?> <?= $row['reference_id'] ? '#'.$row['reference_id'] : '' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span>Page <?= $page ?> of <?= $last_page ?></span>
          <div class="flex gap-1">
            <?php for ($p=max(1,$page-2); $p<=min($last_page,$page+2); $p++): ?>
              <a href="?page=<?= $p ?><?= $customerId?'&customer_id='.$customerId:'' ?>"
                 class="px-3 py-1 rounded border <?= $p===$page?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
