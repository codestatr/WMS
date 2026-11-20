<?php /* Public announcements feed */ ?>
<div class="max-w-2xl space-y-5">
  <h1 class="text-2xl font-bold text-brand-800"><?= te('public.announcements_title') ?></h1>

  <?php if (empty($items)): ?>
    <div class="rounded-md border border-gray-200 bg-white p-10 text-center text-gray-400">
      <?= ui_icon('bell', 'ui-icon text-4xl') ?>
      <p class="mt-2"><?= te('public.no_announcements') ?></p>
    </div>
  <?php else: ?>
    <?php foreach ($items as $ann): ?>
      <article class="bg-white rounded-md border border-gray-200 p-5 space-y-2">
        <?php if (!empty($ann['type']) && $ann['type'] !== 'general'): ?>
          <span class="inline-block text-xs text-gray-400 uppercase tracking-wide"><?= e($ann['type']) ?></span>
        <?php endif; ?>
        <h2 class="font-semibold text-gray-900"><?= e($ann['title']) ?></h2>
        <div class="text-sm text-gray-600 leading-relaxed"><?= nl2br(e($ann['body'])) ?></div>
        <p class="text-xs text-gray-400 pt-1">
          <?= e(date('d M Y', strtotime($ann['published_at'] ?? $ann['created_at']))) ?>
        </p>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
