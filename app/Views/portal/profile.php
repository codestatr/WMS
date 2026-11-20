<?php /* Portal profile */ ?>
<div class="space-y-5">
  <h1 class="text-xl font-bold text-brand-800"><?= t('common.auto.my_profile') ?></h1>

  <div class="bg-white rounded-md border border-gray-200 p-5">
    <div class="flex items-center gap-4 mb-5">
      <div class="w-16 h-16 rounded-md bg-brand-100 flex items-center justify-center text-2xl font-bold text-brand-800">
        <?= mb_strtoupper(mb_substr($customer['name'], 0, 1)) ?>
      </div>
      <div>
        <p class="font-semibold"><?= e($customer['name']) ?></p>
        <p class="text-sm font-mono text-gray-500"><?= e($customer['phone']) ?></p>
        <p class="text-xs text-gray-400 mt-0.5">
          <?= e(ucfirst($customer['type'])) ?> ·
          Since <?= e(date('M Y', strtotime($customer['created_at']))) ?>
        </p>
      </div>
    </div>

    <form method="POST" action="/portal/profile" class="space-y-4" novalidate>
      <?= csrf_field() ?>
      <div>
        <label for="name" class="block text-sm font-medium text-gray-700 mb-1">Full Name *</label>
        <input type="text" id="name" name="name"
               value="<?= e($customer['name']) ?>"
               class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
               required maxlength="200">
      </div>
      <div>
        <label for="email" class="block text-sm font-medium text-gray-700 mb-1">Email (optional)</label>
        <input type="email" id="email" name="email"
               value="<?= e($customer['email'] ?? '') ?>"
               class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
        <p class="w-full rounded-lg border border-gray-100 bg-gray-50 px-3 py-2.5 text-sm font-mono text-gray-500">
          <?= e($customer['phone']) ?>
        </p>
        <p class="text-xs text-gray-400 mt-1">To change your phone number please contact support.</p>
      </div>
      <div>
        <label for="language" class="block text-sm font-medium text-gray-700 mb-1"><?= t('common.auto.preferred_language') ?></label>
        <select id="language" name="language"
                class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800">
          <option value="en" <?= ($customer['language'] ?? 'en')==='en' ? 'selected' : '' ?>>English</option>
          <option value="sw" <?= ($customer['language'] ?? '')==='sw' ? 'selected' : '' ?>>Swahili</option>
        </select>
      </div>
      <button type="submit"
              class="w-full rounded-lg bg-brand-800 text-white font-semibold py-2.5 text-sm hover:bg-brand-700">
        Save Changes
      </button>
    </form>
  </div>

  <form method="POST" action="/portal/logout" class="text-center">
    <?= csrf_field() ?>
    <button type="submit" class="text-sm text-gray-500 hover:text-red-600 underline">Sign out</button>
  </form>
</div>
