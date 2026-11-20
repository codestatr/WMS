<?php /* Platform - system health */ ?>
<div class="space-y-5">
  <div class="flex items-center gap-3">
    <a href="/platform/dashboard" class="text-muted hover:text-base">← Platform</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.system_health') ?></h2>
  </div>

  <!-- PHP extensions -->
  <div class="card">
    <h3 class="font-semibold text-sm mb-3"><?= t('common.auto.php_environment') ?></h3>
    <div class="grid grid-cols-2 md:grid-cols-3 gap-3 text-sm">
      <div class="flex justify-between"><span class="text-muted"><?= t('common.auto.php_version') ?></span><span class="font-mono"><?= e($phpInfo['version']) ?></span></div>
      <?php foreach (['intl','sodium','gd','mbstring','openssl'] as $ext): ?>
        <div class="flex justify-between">
          <span class="text-muted"><?= $ext ?></span>
          <span class="<?= $phpInfo[$ext]?'text-green-700':'text-red-600' ?> font-medium">
            <?= $phpInfo[$ext] ? 'loaded' : 'missing' ?>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Table counts -->
  <div class="card">
    <h3 class="font-semibold text-sm mb-3"><?= t('common.auto.table_row_counts') ?></h3>
    <div class="grid grid-cols-2 md:grid-cols-3 gap-2">
      <?php foreach ($counts as $table => $count): ?>
        <div class="flex justify-between text-sm border-b border-surface pb-1">
          <span class="font-mono text-muted text-xs"><?= e($table) ?></span>
          <span class="font-medium"><?= number_format($count) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
