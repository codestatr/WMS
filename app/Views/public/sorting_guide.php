<?php /* Public waste sorting guide */ ?>
<div class="space-y-6">
  <div>
    <h1 class="text-2xl font-bold text-brand-800"><?= te('public.sorting_guide_title') ?></h1>
    <p class="text-sm text-gray-500 mt-1"><?= te('public.sorting_guide_subtitle') ?></p>
  </div>

  <?php if (empty($byCategory)): ?>
    <div class="rounded-xl border border-gray-200 bg-white p-10 text-center text-gray-400">
      <?= ui_icon('recycle', 'ui-icon text-4xl') ?>
      <p class="mt-2"><?= te('public.sorting_guide_empty') ?></p>
    </div>
  <?php else: ?>
    <?php foreach ($byCategory as $category => $items): ?>
      <section aria-labelledby="cat-<?= e(preg_replace('/\W+/','-',strtolower($category))) ?>">
        <h2 id="cat-<?= e(preg_replace('/\W+/','-',strtolower($category))) ?>"
            class="text-lg font-semibold text-gray-800 mb-3 flex items-center gap-2">
          <?php if (!empty($items[0]['icon'])): ?>
            <span aria-hidden="true"><?= e($items[0]['icon']) ?></span>
          <?php endif; ?>
          <?= e($category) ?>
        </h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <?php foreach ($items as $item): ?>
            <div class="rounded-xl border border-gray-200 bg-white p-4 flex gap-4">
              <?php if (!empty($item['color_hex'])): ?>
                <div class="w-3 rounded-full flex-shrink-0 self-stretch" style="background-color: <?= e($item['color_hex']) ?>;" aria-hidden="true"></div>
              <?php endif; ?>
              <div class="flex-1 space-y-1">
                <p class="font-semibold text-gray-800"><?= e($item['name'] ?? '') ?></p>
                <?php if (!empty($item['description'])): ?>
                  <p class="text-sm text-gray-600"><?= e($item['description']) ?></p>
                <?php endif; ?>
                <?php if (!empty($item['examples'])): ?>
                  <p class="text-xs text-gray-400"><?= te('public.examples') ?>: <?= e($item['examples']) ?></p>
                <?php endif; ?>
                <?php if (!empty($item['tips'])): ?>
                  <p class="text-xs text-green-700 bg-green-50 rounded px-2 py-1 mt-1">
                    <?= e($item['tips']) ?>
                  </p>
                <?php endif; ?>
                <?php if (!empty($item['is_hazardous'])): ?>
                  <p class="text-xs text-red-600 font-medium mt-1"><?= ui_icon('alert') ?> <?= te('public.hazardous_warning') ?></p>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
