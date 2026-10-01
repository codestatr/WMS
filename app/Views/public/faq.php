<?php /* Public FAQ - accordion */ ?>
<div class="max-w-2xl space-y-6">
  <h1 class="text-2xl font-bold text-brand-800"><?= te('public.faq_title') ?></h1>

  <?php if (empty($byCategory)): ?>
    <div class="rounded-xl border border-gray-200 bg-white p-10 text-center text-gray-400">
      <?= ui_icon('message', 'ui-icon text-4xl') ?>
      <p class="mt-2"><?= te('public.faq_empty') ?></p>
    </div>
  <?php else: ?>
    <?php foreach ($byCategory as $category => $faqs): ?>
      <section>
        <?php if ($category !== 'General' || count($byCategory) > 1): ?>
          <h2 class="text-base font-semibold text-gray-700 mb-3 uppercase tracking-wide text-xs"><?= e($category) ?></h2>
        <?php endif; ?>
        <div class="bg-white border border-gray-200 rounded-xl divide-y divide-gray-100">
          <?php foreach ($faqs as $i => $faq): ?>
            <details class="group p-4" <?= $i === 0 ? 'open' : '' ?>>
              <summary class="flex justify-between items-center cursor-pointer list-none select-none gap-4">
                <span class="font-medium text-gray-800 text-sm"><?= e($faq['question']) ?></span>
                <span class="text-gray-400 group-open:rotate-180 transition-transform flex-shrink-0" aria-hidden="true">▾</span>
              </summary>
              <div class="mt-3 text-sm text-gray-600 leading-relaxed prose prose-sm max-w-none">
                <?= nl2br(e($faq['answer'])) ?>
              </div>
            </details>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
