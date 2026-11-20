<?php /* Driver end-of-day summary */ ?>
<div class="space-y-4">
  <h2 class="font-bold text-lg"><?= t('common.auto.end_of_day_summary') ?></h2>
  <p class="text-sm text-muted"><?= e(date('D d M Y', strtotime($date))) ?></p>

  <div class="grid grid-cols-2 gap-3">
    <?php
    $stats = [
      ['Total Stops',   $summary['total']      ?? 0, 'bg-brand-800 text-white'],
      ['Completed',     $summary['completed']  ?? 0, 'bg-green-600 text-white'],
      ['Skipped',       $summary['skipped']    ?? 0, 'bg-amber-500 text-white'],
      ['Problems',      $summary['problems']   ?? 0, 'bg-red-600 text-white'],
    ];
    foreach ($stats as [$label, $value, $cls]):
    ?>
      <div class="card text-center <?= $cls ?>">
        <p class="text-3xl font-bold"><?= (int)$value ?></p>
        <p class="text-sm mt-1 opacity-80"><?= e($label) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if (!empty($summary['total_weight_kg'])): ?>
  <div class="card text-center">
    <p class="text-2xl font-bold text-brand-800"><?= number_format((float)$summary['total_weight_kg'], 1) ?> kg</p>
    <p class="text-sm text-muted mt-1"><?= t('common.auto.total_weight_collected') ?></p>
  </div>
  <?php endif; ?>

  <!-- Mileage input -->
  <div class="card space-y-3">
    <h3 class="font-semibold text-sm">End-of-day readings</h3>
    <form method="POST" action="/driver/end-of-day" class="space-y-3">
      <?= csrf_field() ?>
      <input type="hidden" name="date" value="<?= e($date) ?>">
      <div>
        <label for="odometer_end" class="form-label text-xs">Odometer at end (km)</label>
        <input type="number" id="odometer_end" name="odometer_end" min="0" step="1"
               class="form-input" inputmode="numeric">
      </div>
      <div>
        <label for="cash_collected" class="form-label text-xs">Cash collected (<?= e($tenant?->currencyCode() ?? 'KES') ?> minor units)</label>
        <input type="number" id="cash_collected" name="cash_collected" min="0" step="1"
               class="form-input" inputmode="numeric" placeholder="0">
      </div>
      <div>
        <label for="summary_notes" class="form-label text-xs">Notes</label>
        <textarea id="summary_notes" name="notes" rows="2" class="form-input"></textarea>
      </div>
      <button type="submit" class="btn-primary w-full justify-center">Submit End-of-Day Report</button>
    </form>
  </div>

  <a href="/driver/jobs?date=<?= urlencode($date) ?>" class="btn-secondary w-full justify-center">
    ← Back to job list
  </a>
</div>
