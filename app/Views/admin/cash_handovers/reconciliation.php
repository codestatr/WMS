<?php /* Monthly cash reconciliation summary */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3">
      <a href="/cash-handovers" class="text-muted hover:text-base">← Handovers</a>
      <h2 class="text-xl font-bold text-brand-800">Cash Reconciliation</h2>
    </div>
    <form method="GET" class="flex gap-2 items-center">
      <label class="form-label mb-0">Month</label>
      <input type="month" name="month" value="<?= e($month) ?>" class="form-input">
      <button type="submit" class="btn-primary text-sm">Go</button>
    </form>
  </div>

  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted">No confirmed handovers for <?= e($month) ?>.</div>
    <?php else: ?>
      <?php
      $totalSubmitted = array_sum(array_column($rows,'submitted_total'));
      $totalConfirmed = array_sum(array_column($rows,'confirmed_total'));
      $totalVariance  = $totalConfirmed - $totalSubmitted;
      ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th>Driver</th>
            <th class="text-center">Handovers</th>
            <th class="text-end">Submitted</th>
            <th class="text-end">Confirmed</th>
            <th class="text-end">Variance</th>
            <th class="text-center">Rejected</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <?php $v = (int)$r['variance']; ?>
            <tr>
              <td class="font-medium"><?= e($r['driver_name']) ?></td>
              <td class="text-center text-sm"><?= (int)$r['handover_count'] ?></td>
              <td class="text-end text-sm"><?= format_money((int)$r['submitted_total'],$currency) ?></td>
              <td class="text-end text-sm font-medium"><?= format_money((int)$r['confirmed_total'],$currency) ?></td>
              <td class="text-end text-sm <?= $v < 0 ? 'text-red-600 font-medium' : ($v > 0 ? 'text-green-700' : 'text-muted') ?>">
                <?= ($v>=0?'+':'') . format_money($v,$currency) ?>
              </td>
              <td class="text-center text-sm <?= (int)$r['rejected_count']>0?'text-red-600 font-medium':'' ?>">
                <?= (int)$r['rejected_count'] ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot class="font-bold bg-surface-tint">
          <tr>
            <td>Total</td>
            <td></td>
            <td class="text-end"><?= format_money((int)$totalSubmitted,$currency) ?></td>
            <td class="text-end"><?= format_money((int)$totalConfirmed,$currency) ?></td>
            <td class="text-end <?= $totalVariance < 0 ? 'text-red-600' : ($totalVariance > 0 ? 'text-green-700' : '') ?>">
              <?= ($totalVariance>=0?'+':'') . format_money((int)$totalVariance,$currency) ?>
            </td>
            <td></td>
          </tr>
        </tfoot>
      </table>
    <?php endif; ?>
  </div>
</div>
