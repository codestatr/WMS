<?php /* Portal self-registration */ ?>
<div class="space-y-6">
  <div class="text-center">
    <h1 class="text-2xl font-bold text-brand-800"><?= t('common.auto.create_account') ?></h1>
    <p class="text-sm text-gray-500 mt-1">Register your household or business for waste collection service.</p>
  </div>

  <form method="POST" action="/portal/register" class="bg-white rounded-md border border-gray-200 p-6 space-y-4" novalidate>
    <?= csrf_field() ?>
    <?php foreach ([
      ['name',  'text',  'Full Name', true,  'John Doe',         []],
      ['phone', 'tel',   'Phone Number', true, '+254700000000',  $errors['phone'] ?? []],
      ['email', 'email', 'Email (optional)', false, 'you@example.com', []],
    ] as [$name, $type, $label, $req, $placeholder, $errs]): ?>
      <div>
        <label for="<?= e($name) ?>" class="block text-sm font-medium text-gray-700 mb-1">
          <?= e($label) ?> <?php if ($req): ?><span class="text-red-500" aria-hidden="true">*</span><?php endif; ?>
        </label>
        <input type="<?= e($type) ?>" id="<?= e($name) ?>" name="<?= e($name) ?>"
               value="<?= e($old[$name] ?? '') ?>"
               class="w-full rounded-lg border <?= !empty($errs) ? 'border-red-500' : 'border-gray-300' ?>
                      px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800"
               placeholder="<?= e($placeholder) ?>" <?= $req ? 'required' : '' ?>>
        <?php if (!empty($errs)): ?>
          <p class="text-red-600 text-xs mt-1" role="alert"><?= e($errs[0]) ?></p>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <div>
      <label for="language" class="block text-sm font-medium text-gray-700 mb-1"><?= t('common.auto.preferred_language') ?></label>
      <select id="language" name="language" class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800">
        <option value="en" <?= ($old['language']??'en')==='en'?'selected':'' ?>>English</option>
        <option value="sw" <?= ($old['language']??'')==='sw'?'selected':'' ?>>Swahili</option>
      </select>
    </div>

    <div>
      <label for="password" class="block text-sm font-medium text-gray-700 mb-1">Password (for email login)</label>
      <input type="password" id="password" name="password" minlength="8" autocomplete="new-password"
             class="w-full rounded-lg border <?= !empty($errors['password']) ? 'border-red-500' : 'border-gray-300' ?> px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800">
      <?php if (!empty($errors['password'])): ?><p class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['password'][0]) ?></p><?php endif; ?>
    </div>
    <div>
      <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-1"><?= t('common.auto.confirm_password') ?></label>
      <input type="password" id="password_confirmation" name="password_confirmation" minlength="8" autocomplete="new-password"
             class="w-full rounded-lg border <?= !empty($errors['password_confirmation']) ? 'border-red-500' : 'border-gray-300' ?> px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-brand-800">
      <?php if (!empty($errors['password_confirmation'])): ?><p class="text-red-600 text-xs mt-1" role="alert"><?= e($errors['password_confirmation'][0]) ?></p><?php endif; ?>
    </div>

    <button type="submit"
            class="w-full rounded-lg bg-brand-800 text-white font-semibold py-2.5 text-sm
                   hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-800 focus:ring-offset-2">
      Register
    </button>
  </form>

  <p class="text-center text-sm text-gray-500">
    Already registered?
    <a href="/portal/login" class="text-brand-800 font-medium hover:underline">Sign in</a>
  </p>
</div>
