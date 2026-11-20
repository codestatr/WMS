<?php
$statusColors = ['submitted'=>'badge-warning','confirmed'=>'badge-success','rejected'=>'badge-danger'];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= te('cash.heading') ?></h2>
    <a href="/cash-handovers/reconciliation" class="btn-secondary text-sm"><?= ui_icon('chart') ?> <?= te('cash.monthly_reconciliation') ?></a>
  </div>

  <!-- Summary -->
  <div class="grid grid-cols-2 gap-3">
    <div class="card text-center">
      <p class="text-lg font-bold text-green-700"><?= format_money((int)($totals['confirmed_total']??0),$currency) ?></p>
      <p class="text-xs text-muted"><?= te('cash.confirmed_this_month') ?></p>
    </div>
    <div class="card text-center">
      <p class="text-lg font-bold text-yellow-600"><?= format_money((int)($totals['pending_total']??0),$currency) ?></p>
      <p class="text-xs text-muted"><?= te('cash.awaiting_confirmation') ?></p>
    </div>
  </div>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label class="form-label"> <?= te('common.status') ?></label>
      <select name="status" class="form-input">
        <option value=""><?= te('common.all') ?></option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label"> <?= te('common.date') ?></label>
      <input type="date" name="date" value="<?= e($filters['date']??'') ?>" class="form-input">
    </div>
    <div>
      <label class="form-label"> <?= te('common.driver') ?></label>
      <select name="driver_id" class="form-input">
        <option value=""><?= te('cash.all_drivers') ?></option>
        <?php foreach ($drivers as $d): ?>
          <option value="<?= (int)$d['id'] ?>" <?= ($filters['driver_id']??'')===(string)$d['id']?'selected':'' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="btn-primary"> <?= te('action.filter') ?></button>
    <?php if (array_filter($filters)): ?><a href="/cash-handovers" class="btn-secondary"> <?= te('action.clear') ?></a><?php endif; ?>
  </form>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('money', 'ui-icon text-4xl') ?>
        <p class="mt-2"><?= te('cash.empty') ?></p>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th><?= te('common.date') ?></th>
            <th><?= te('common.driver') ?></th>
            <th class="text-end"><?= te('cash.submitted') ?></th>
            <th class="text-end"><?= te('cash.confirmed') ?></th>
            <th class="text-end"><?= te('cash.variance') ?></th>
            <th>Status</th>
            <th><?= te('cash.confirmed_by') ?></th>
            <th><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $h): ?>
            <?php
            $submitted = (int)$h['amount_submitted_minor'];
            $confirmed = (int)($h['amount_confirmed_minor'] ?? 0);
            $variance  = $confirmed - $submitted;
            ?>
            <tr>
              <td class="text-sm"><?= e(substr($h['handover_date'],0,10)) ?></td>
              <td><?= e($h['driver_name'] ?? '-') ?></td>
              <td class="text-end font-medium text-sm"><?= format_money($submitted,$currency) ?></td>
              <td class="text-end text-sm"><?= $confirmed ? format_money($confirmed,$currency) : '-' ?></td>
              <td class="text-end text-sm <?= $variance < 0 ? 'text-red-600' : ($variance > 0 ? 'text-green-700' : 'text-muted') ?>">
                <?= $confirmed ? (($variance >= 0 ? '+' : '') . format_money($variance,$currency)) : '-' ?>
              </td>
              <td><span class="badge <?= $statusColors[$h['status']] ?? 'badge-neutral' ?> text-xs"><?= e(ucfirst($h['status'])) ?></span></td>
              <td class="text-xs text-muted"><?= e($h['confirmed_by_name'] ?? '-') ?></td>
              <td class="text-end">
                <a href="/cash-handovers/<?= (int)$h['id'] ?>" class="text-sm text-link hover:underline"><?= te('action.view') ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span><?= te('common.page') ?> <?= $page ?> <?= te('common.of') ?> <?= $last_page ?></span>
          <div class="flex gap-1">
            <?php for ($p=max(1,$page-2); $p<=min($last_page,$page+2); $p++): ?>
              <a href="?page=<?= $p ?>" class="px-3 py-1 rounded border <?= $p===$page?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
