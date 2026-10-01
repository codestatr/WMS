<?php /* Generic static page - privacy policy, terms of service */ ?>
<div class="max-w-2xl space-y-4">
  <h1 class="text-2xl font-bold text-brand-800"><?= e($title ?? '') ?></h1>
  <div class="bg-white rounded-xl border border-gray-200 p-6 prose prose-sm max-w-none text-gray-700">
    <?= $content ?? '' ?>
  </div>
</div>
