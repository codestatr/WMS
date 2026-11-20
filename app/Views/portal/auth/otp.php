<?php /* Portal OTP verification */ ?>
<div class="space-y-6">
  <div class="text-center">
    <h1 class="text-2xl font-bold text-brand-800"><?= t('common.auto.enter_code') ?></h1>
    <p class="text-sm text-gray-500 mt-1">
      We sent a 6-digit code to <strong><?= e(substr($phone,0,4).'****'.substr($phone,-3)) ?></strong>
    </p>
  </div>

  <form method="POST" action="/portal/auth/verify-otp" class="bg-white rounded-md border border-gray-200 p-6 space-y-4" novalidate>
    <?= csrf_field() ?>
    <div>
      <label for="code" class="block text-sm font-medium text-gray-700 mb-1">
        Verification Code
      </label>
      <input type="text" id="code" name="code"
             class="w-full rounded-lg border <?= !empty($errors['code']) ? 'border-red-500' : 'border-gray-300' ?>
                    px-3 py-2.5 text-center text-2xl font-mono tracking-widest
                    focus:outline-none focus:ring-2 focus:ring-brand-800"
             maxlength="6" pattern="\d{6}" inputmode="numeric"
             autocomplete="one-time-code" autofocus required
             aria-describedby="<?= !empty($errors['code']) ? 'code-error' : '' ?>">
      <?php if (!empty($errors['code'])): ?>
        <p id="code-error" class="text-red-600 text-xs mt-1 text-center" role="alert"><?= e($errors['code'][0]) ?></p>
      <?php endif; ?>
    </div>
    <button type="submit"
            class="w-full rounded-lg bg-brand-800 text-white font-semibold py-2.5 text-sm
                   hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-800 focus:ring-offset-2">
      Verify &amp; Sign In
    </button>
  </form>

  <p class="text-center text-sm text-gray-500">
    Wrong number?
    <a href="/portal/login" class="text-brand-800 font-medium hover:underline">Go back</a>
  </p>
</div>
