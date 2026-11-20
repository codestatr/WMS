<?php
$statusColors = ['pending'=>'badge-warning','active'=>'badge-success','suspended'=>'badge-danger','inactive'=>'badge-neutral'];
$scoreColor   = fn(int $s): string => $s >= 80 ? 'text-green-700' : ($s >= 60 ? 'text-yellow-600' : 'text-red-600');
?>
<div class="space-y-5">
  <!-- Header -->
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div>
      <div class="flex items-center gap-3">
        <a href="/collectors" class="text-muted hover:text-base">← Collectors</a>
        <span class="badge <?= $statusColors[$collector['status']] ?? 'badge-neutral' ?>"><?= e(ucfirst($collector['status'])) ?></span>
      </div>
      <h2 class="text-xl font-bold text-brand-800 mt-1"><?= e($collector['name']) ?></h2>
      <p class="text-sm text-muted font-mono"><?= e($collector['phone']) ?></p>
    </div>
    <div class="flex gap-2 flex-wrap">
      <?php if ($gate?->allows('collectors.manage')): ?>
        <a href="/collectors/<?= (int)$collector['id'] ?>/edit" class="btn-secondary text-sm"><?= t('action.edit') ?></a>
        <?php if ($collector['status'] === 'pending'): ?>
          <form method="POST" action="/collectors/<?= (int)$collector['id'] ?>/approve"><?= csrf_field() ?>
            <button class="btn-primary text-sm"><?= t('action.approve') ?></button>
          </form>
        <?php elseif ($collector['status'] === 'active'): ?>
          <form method="POST" action="/collectors/<?= (int)$collector['id'] ?>/suspend"><?= csrf_field() ?>
            <button class="btn-danger text-sm" data-confirm="<?= e(t('collectors.confirm_suspend')) ?>"><?= t('action.suspend') ?></button>
          </form>
        <?php elseif ($collector['status'] === 'suspended'): ?>
          <form method="POST" action="/collectors/<?= (int)$collector['id'] ?>/reactivate"><?= csrf_field() ?>
            <button class="btn-primary text-sm"><?= t('action.reactivate') ?></button>
          </form>
        <?php endif; ?>
        <form method="POST" action="/collectors/<?= (int)$collector['id'] ?>/score"><?= csrf_field() ?>
          <button class="btn-secondary text-sm"><?= ui_icon('refresh') ?> <?= t('collectors.recompute_score') ?></button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Stats strip -->
  <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
    <?php
    $statItems = [
      [t('collectors.tasks_assigned'),  number_format((int)($stats['total_assigned'] ?? 0))],
      ['Completed',       number_format((int)($stats['completed']       ?? 0))],
      [t('collectors.pending_earnings'),format_money((int)($stats['earnings_pending_minor'] ?? 0), $currency)],
      [t('collectors.lifetime_earned'), format_money((int)($stats['earnings_lifetime_minor'] ?? 0), $currency)],
    ];
    foreach ($statItems as [$lbl,$val]):
    ?>
      <div class="card text-center">
        <p class="text-lg font-bold text-brand-800"><?= e($val) ?></p>
        <p class="text-xs text-muted"><?= e($lbl) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

    <!-- Left: info + today's tasks -->
    <div class="lg:col-span-2 space-y-4">

      <!-- Today's tasks -->
      <div class="card">
        <h3 class="font-semibold mb-3"><?= t('collectors.todays_assignments') ?></h3>
        <?php if (empty($today)): ?>
          <p class="text-sm text-muted"><?= t('collectors.no_assignments_today') ?></p>
        <?php else: ?>
          <ul class="divide-y divide-surface">
            <?php foreach ($today as $t): ?>
              <li class="py-2 flex justify-between items-center gap-4">
                <div>
                  <p class="text-sm font-medium"><?= e($t['customer_name'] ?? $t['plus_code'] ?? '#'.$t['collection_task_id']) ?></p>
                  <p class="text-xs text-muted font-mono"><?= e($t['plus_code'] ?? '') ?></p>
                </div>
                <span class="badge <?= $t['task_status']==='completed'?'badge-success':($t['task_status']==='missed'?'badge-danger':'badge-warning') ?>">
                  <?= e(ucfirst($t['task_status'])) ?>
                </span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <?php if (($collector['status'] ?? '') === 'active' && $gate?->allows('collectors.manage')): ?>
      <div class="card">
        <h3 class="font-semibold mb-3"><?= t('collectors.assign_task_heading') ?></h3>
        <?php if (empty($availableTasks)): ?>
          <p class="text-sm text-muted"><?= t('collectors.no_available_tasks') ?></p>
        <?php else: ?>
          <form method="POST" action="/collectors/<?= (int)$collector['id'] ?>/assign" class="flex flex-wrap items-end gap-3">
            <?= csrf_field() ?>
            <div class="min-w-64 flex-1">
              <label for="task_id" class="form-label"><?= t('collectors.collection_task') ?></label>
              <select id="task_id" name="task_id" class="form-input" required>
                <option value=""><?= t('collectors.choose_task') ?></option>
                <?php foreach ($availableTasks as $task): ?>
                  <option value="<?= (int)$task['id'] ?>">
                    #<?= (int)$task['id'] ?> · <?= e($task['task_label']) ?><?= !empty($task['plus_code']) ? ' · '.e($task['plus_code']) : '' ?><?= !empty($task['scheduled_date']) ? ' · '.e($task['scheduled_date']) : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <button type="submit" class="btn-primary"><?= t('collectors.assign_task') ?></button>
          </form>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if ($gate?->allows('collectors.manage')): ?>
      <form method="POST" action="/collectors/<?= (int)$collector['id'] ?>/earnings/manual" class="card space-y-3">
        <?= csrf_field() ?>
        <div>
          <h3 class="font-semibold"><?= t('collectors.record_earning') ?></h3>
          <p class="text-xs text-muted mt-1"><?= t('collectors.earning_pending_note') ?></p>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label for="earning_type" class="form-label"><?= t('collectors.earning_type') ?></label>
            <select id="earning_type" name="type" class="form-input" required>
              <option value="bonus"><?= t('collectors.manual_bonus') ?></option>
              <option value="quality_bonus"><?= t('collectors.quality_bonus') ?></option>
              <option value="per_pickup"><?= t('collectors.per_pickup') ?></option>
              <option value="per_kg"><?= t('collectors.per_kilogram') ?></option>
              <option value="per_material"><?= t('collectors.material_recovery') ?></option>
            </select>
          </div>
          <div>
            <?php $zeroDecimalCurrency = in_array(strtoupper($currency), ['UGX','TZS','RWF','BIF'], true); ?>
            <label for="earning_amount" class="form-label">Amount (<?= e($currency) ?>)</label>
            <input id="earning_amount" name="amount" type="number" class="form-input"
                   min="<?= $zeroDecimalCurrency ? '1' : '0.01' ?>"
                   step="<?= $zeroDecimalCurrency ? '1' : '0.01' ?>" required>
          </div>
        </div>
        <div>
            <label for="earning_description" class="form-label"><?= t('collectors.reason_description') ?></label>
          <input id="earning_description" name="description" type="text" class="form-input"
                 maxlength="255" minlength="3" placeholder="e.g. April community cleanup bonus" required>
        </div>
        <div class="flex justify-end">
          <button type="submit" class="btn-primary"><?= t('collectors.record_pending_earning') ?></button>
        </div>
      </form>
      <?php endif; ?>

      <!-- Recent earnings -->
      <div class="card p-0 overflow-x-auto">
        <div class="px-4 py-3 border-b border-surface font-semibold text-sm"><?= t('collectors.recent_earnings') ?></div>
        <?php if (empty($earnings)): ?>
          <div class="p-6 text-center text-muted text-sm"><?= t('collectors.no_earnings') ?></div>
        <?php else: ?>
          <table class="table-brand">
            <thead><tr><th>Date</th><th>Type</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($earnings as $e): ?>
                <tr>
                  <td class="text-xs text-muted"><?= e(substr($e['created_at'],0,10)) ?></td>
                  <td class="text-sm"><?= e(ucfirst(str_replace('_',' ',$e['type']))) ?></td>
                  <td class="text-end font-medium text-sm"><?= format_money((int)$e['amount_minor'],$currency) ?></td>
                  <td><span class="badge <?= $e['status']==='paid'?'badge-success':'badge-warning' ?> text-xs"><?= e(ucfirst($e['status'])) ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <!-- Right: score history + payouts -->
    <div class="space-y-4">

      <!-- Latest score -->
      <?php $latest = $scores[0] ?? null; ?>
      <div class="card text-center">
        <p class="text-xs text-muted mb-1"><?= t('collectors.performance_score') ?></p>
        <p class="text-5xl font-bold <?= $latest ? $scoreColor((int)$latest['overall_score']) : 'text-muted' ?>">
          <?= $latest ? (int)$latest['overall_score'] : '-' ?>
        </p>
        <p class="text-xs text-muted mt-1"><?= $latest ? e(substr($latest['period_start'],0,7)) : 'No data' ?></p>
        <?php if ($latest): ?>
          <div class="mt-3 text-xs text-muted space-y-1">
            <div class="flex justify-between"><span>Completion (50%)</span><span><?= (int)round((float)$latest['completion_pct']) ?>%</span></div>
            <div class="flex justify-between"><span>Sorting quality (30%)</span><span><?= $latest['sorting_quality_avg'] !== null ? (int)round((float)$latest['sorting_quality_avg']) . '%' : 'Not rated; excluded' ?></span></div>
            <div class="flex justify-between"><span>Problem reports (20%)</span><span><?= (int)$latest['complaint_count'] ?></span></div>
            <p class="text-start pt-2 border-t border-surface">Score = weighted completion, sorting quality, and problem-free assignments. Unrated quality is excluded.</p>
          </div>
        <?php endif; ?>
      </div>

      <!-- Score history mini chart -->
      <?php if (count($scores) > 1): ?>
        <div class="card">
          <p class="text-xs font-semibold text-muted mb-2"><?= t('collectors.score_history') ?></p>
          <div class="flex items-end gap-1 h-16">
            <?php foreach (array_reverse($scores) as $s): ?>
              <?php $h = max(4, (int)$s['overall_score']); ?>
              <div class="flex-1 rounded-t <?= (int)$s['overall_score']>=80?'bg-green-500':((int)$s['overall_score']>=60?'bg-yellow-400':'bg-red-400') ?>"
                   style="height:<?= $h ?>%"
                   title="<?= e(substr($s['period_start'],0,7)) ?>: <?= (int)$s['overall_score'] ?>"></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <!-- Recent payouts -->
      <?php if (!empty($payouts)): ?>
        <div class="card p-0 overflow-x-auto">
          <div class="px-4 py-2 border-b border-surface text-xs font-semibold text-muted">Payouts</div>
          <ul class="divide-y divide-surface">
            <?php foreach ($payouts as $p): ?>
              <li class="px-4 py-2 flex justify-between items-center text-sm">
                <div>
                  <p class="font-mono text-xs">Payout #<?= (int) $p['batch_id'] ?></p>
                  <p class="text-xs text-muted"><?= e(substr($p['created_at'],0,10)) ?></p>
                </div>
                <div class="text-end">
                  <p class="font-medium"><?= format_money((int)$p['amount_minor'],$currency) ?></p>
                  <span class="badge badge-<?= $p['item_status']==='paid'?'success':($p['item_status']==='failed'?'danger':'warning') ?> text-xs"><?= e(ucfirst($p['item_status'])) ?></span>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <!-- Delete -->
      <?php if ($gate?->allows('collectors.manage') && $collector['status']==='inactive'): ?>
        <form method="POST" action="/collectors/<?= (int)$collector['id'] ?>/delete" class="card text-center">
          <?= csrf_field() ?>
          <p class="text-xs text-muted mb-2"><?= t('collectors.inactive_delete_note') ?></p>
          <button type="submit" class="btn-danger text-sm w-full"
                  data-confirm="Permanently delete this collector?">Delete</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
