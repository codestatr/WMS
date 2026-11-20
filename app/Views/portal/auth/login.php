<?php /* Portal login - phone + OTP */ ?>
<div class="space-y-6">
  <div class="text-center">
    <h1 class="text-2xl font-bold text-brand-800"><?= t('common.auto.customer_portal') ?></h1>
    <p class="text-sm text-gray-500 mt-1">Enter your registered phone number to receive a verification code.</p>
  </div>

  <?php if (!empty($errors['_global'])): ?>
    <div role="alert" class="rounded-md bg-red-50 border border-red-200 px-4 py-3 text-red-800 text-sm">
      <?= e($errors['_global'][0]) ?>
    </div>
  <?php endif; ?>

  <form method="POST" action="/portal/auth/request-otp" class="bg-white rounded-md border border-gray-200 p-6 space-y-4" novalidate>
    <?= csrf_field() ?>
    <div>
      <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">
        Phone Number <span class="text-red-500" aria-hidden="true">*</span>
      </label>
      <input type="tel" id="phone" name="phone"
             value="<?= e($old['phone'] ?? '') ?>"
             class="w-full rounded-lg border <?= !empty($errors['phone']) ? 'border-red-500' : 'border-gray-300' ?>
                    px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
             placeholder="+254700000000" required autocomplete="tel"
             aria-describedby="<?= !empty($errors['phone']) ? 'phone-error' : '' ?>">
      <?php if (!empty($errors['phone'])): ?>
        <p id="phone-error" class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['phone'][0]) ?></p>
      <?php endif; ?>
    </div>
    <button type="submit"
            class="w-full rounded-lg bg-brand-800 text-white font-semibold py-2.5 text-sm
                   hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-800 focus:ring-offset-2">
      Send Code
    </button>
  </form>

  <div class="flex items-center gap-3 text-xs text-gray-400" aria-hidden="true">
    <span class="h-px bg-gray-200 flex-1"></span><span>or sign in with email</span><span class="h-px bg-gray-200 flex-1"></span>
  </div>

  <form method="POST" action="/portal/auth/login" class="bg-white rounded-md border border-gray-200 p-6 space-y-4" novalidate>
    <?= csrf_field() ?>
    <div>
      <label for="email" class="block text-sm font-medium text-gray-700 mb-1"><?= t('common.auto.email_address') ?></label>
      <input type="email" id="email" name="email" value="<?= e($old['email'] ?? '') ?>"
             class="w-full rounded-lg border <?= !empty($errors['email']) ? 'border-red-500' : 'border-gray-300' ?> px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
             autocomplete="email" required>
      <?php if (!empty($errors['email'])): ?><p class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['email'][0]) ?></p><?php endif; ?>
    </div>
    <div>
      <label for="password" class="block text-sm font-medium text-gray-700 mb-1">Password</label>
      <input type="password" id="password" name="password"
             class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
             autocomplete="current-password" required>
    </div>
    <button type="submit" class="w-full rounded-lg border border-brand-800 text-brand-800 font-semibold py-2.5 text-sm hover:bg-brand-50 focus:outline-none focus:ring-2 focus:ring-brand-800 focus:ring-offset-2"><?= t('common.auto.sign_in_with_email') ?></button>
  </form>

  <p class="text-center text-sm text-gray-500">
    Not registered?
    <a href="/portal/register" class="text-brand-800 font-medium hover:underline"><?= t('common.auto.create_account') ?></a>
  </p>
</div>
