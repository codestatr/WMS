<?php
/**
 * Flash message banner (renders once, clears session)
 * $flashData is already retrieved in app.php layout.
 */
if (empty($flashData)) return;

$icons = [
    'success' => 'check',
    'error'   => 'close',
    'warning' => 'alert',
    'info'    => 'info',
];
$classes = [
    'success' => 'badge-success border-l-4 border-green-600',
    'error'   => 'badge-danger border-l-4 border-red-600',
    'warning' => 'badge-warning border-l-4 border-amber-500',
    'info'    => 'badge-info border-l-4 border-sky-500',
];
?>
<div class="px-4 md:px-6 pt-3 space-y-2" aria-live="polite">
  <?php foreach ($flashData as $type => $messages): ?>
    <?php foreach ($messages as $message): ?>
      <div class="card flex items-start gap-3 py-3 <?= $classes[$type] ?? $classes['info'] ?>"
           role="alert">
        <span class="text-lg mt-0.5 flex-shrink-0"><?= ui_icon($icons[$type] ?? $icons['info']) ?></span>
        <p class="text-sm"><?= e($message) ?></p>
        <button type="button"
                class="ms-auto text-muted hover:text-base focus-visible:outline-none"
                aria-label="<?= te('action.close') ?>"
                onclick="this.parentElement.remove()"><?= ui_icon('close') ?></button>
      </div>
    <?php endforeach; ?>
  <?php endforeach; ?>
</div>
