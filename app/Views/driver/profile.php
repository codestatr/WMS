<div class="space-y-4">
  <section class="card space-y-4">
    <div><h2 class="font-bold text-lg"><?= t('common.auto.my_profile') ?></h2><p class="text-sm text-muted">Your driver account and licence details.</p></div>
    <form method="POST" action="/driver/profile" class="space-y-4">
      <?= csrf_field() ?>
      <div><label for="driver_name" class="form-label"><?= t('common.auto.full_name') ?></label><input id="driver_name" name="name" class="form-input w-full" value="<?= e($driver['name'] ?? '') ?>" required maxlength="150" autocomplete="name"></div>
      <div><label for="driver_email" class="form-label">Email</label><input id="driver_email" type="email" name="email" class="form-input w-full" value="<?= e($driver['email'] ?? '') ?>" autocomplete="email"></div>
      <button type="submit" class="btn-primary w-full justify-center"><?= t('common.auto.save_profile') ?></button>
    </form>
    <dl class="divide-y divide-surface">
      <?php foreach ([['Phone',$driver['user_phone'] ?? $driver['phone'] ?? 'Not set'],['Licence number',$driver['licence_number'] ?? 'Not recorded'],['Licence class',$driver['licence_class'] ?? 'Not recorded'],['Licence expiry',$driver['licence_expiry'] ?? 'Not recorded'],['Emergency contact',$driver['emergency_contact_name'] ?? 'Not recorded'],['Emergency phone',$driver['emergency_contact_phone'] ?? 'Not recorded'],['Account status',ucfirst((string)($driver['status'] ?? ''))]] as [$label,$value]): ?>
      <div class="py-3"><dt class="text-xs text-muted"><?= e($label) ?></dt><dd class="font-medium"><?= e((string)$value) ?></dd></div>
      <?php endforeach; ?>
    </dl>
  </section>
  <form method="POST" action="/logout" class="card"><?= csrf_field() ?><button type="submit" class="btn-danger w-full justify-center">Sign out</button></form>
</div>
