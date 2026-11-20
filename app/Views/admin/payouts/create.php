<?php /* Create payout batch - preview then confirm */ ?>
<div class="max-w-2xl space-y-4">
  <div class="flex items-center gap-3">
    <a href="/payouts" class="text-muted hover:text-base">← Payout Batches</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.create_payout_batch') ?></h2>
  </div>

  <!-- Period picker (GET preview) -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label for="from" class="form-label"><?= t('common.auto.period_start') ?><span class="text-red-500">*</span></label>
      <input type="date" id="from" name="from" value="<?= e($from) ?>" class="form-input" required>
    </div>
    <div>
      <label for="to" class="form-label"><?= t('common.auto.period_end') ?><span class="text-red-500">*</span></label>
      <input type="date" id="to" name="to" value="<?= e($to) ?>" class="form-input" required>
    </div>
    <button type="submit" class="btn-secondary">Preview</button>
  </form>

  <!-- Preview results -->
  <?php if (!empty($preview)): ?>
    <div class="card space-y-3">
      <h3 class="font-semibold">Earnings Preview: <?= e($from) ?> → <?= e($to) ?></h3>
      <table class="table-brand">
        <thead><tr><th><?= t('common.auto.collector') ?></th><th>Phone</th><th class="text-center">Earnings</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
          <?php foreach ($preview as $p): ?>
            <tr>
              <td><?= e($p['name']) ?></td>
              <td class="font-mono text-sm"><?= e($p['phone']) ?></td>
              <td class="text-center text-sm"><?= (int)$p['earning_count'] ?></td>
              <td class="text-end font-medium"><?= format_money((int)$p['total_minor'],$currency) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr class="font-bold">
            <td colspan="3"><?= t('common.auto.grand_total') ?></td>
            <td class="text-end"><?= format_money((int)$grandTotal,$currency) ?></td>
          </tr>
        </tfoot>
      </table>

      <!-- Confirm form (POST) -->
      <form method="POST" action="/payouts">
        <?= csrf_field() ?>
        <input type="hidden" name="period_start" value="<?= e($from) ?>">
        <input type="hidden" name="period_end"   value="<?= e($to) ?>">
        <div class="flex justify-end gap-3 mt-4">
          <a href="/payouts" class="btn-secondary">Cancel</a>
          <button type="submit" class="btn-primary">Create Batch (<?= count($preview) ?> collectors)</button>
        </div>
      </form>
    </div>
  <?php elseif (isset($preview)): ?>
    <div class="card text-center text-muted py-8">
      <p>No pending earnings found for this period.</p>
    </div>
  <?php endif; ?>
</div>
