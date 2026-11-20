<div class="space-y-4">
  <section class="card space-y-4">
    <div>
      <h2 class="font-bold text-lg"><?= t('common.auto.my_profile') ?></h2>
      <p class="text-sm text-muted">Your collector account details.</p>
    </div>

    <dl class="divide-y divide-surface">
      <div class="py-3">
        <dt class="text-xs text-muted"><?= t('common.auto.full_name') ?></dt>
        <dd class="font-medium"><?= e($collector['name'] ?? '') ?></dd>
      </div>
      <div class="py-3">
        <dt class="text-xs text-muted">Phone</dt>
        <dd class="font-medium"><?= e($collector['phone'] ?? '') ?></dd>
      </div>
      <div class="py-3">
        <dt class="text-xs text-muted">Email</dt>
        <dd class="font-medium"><?= e($collector['email'] ?? 'Not set') ?></dd>
      </div>
      <div class="py-3">
        <dt class="text-xs text-muted"><?= t('common.auto.account_status') ?></dt>
        <dd class="font-medium"><?= e(ucfirst((string) ($collector['status'] ?? ''))) ?></dd>
      </div>
    </dl>
  </section>

  <form method="POST" action="/logout" class="card">
    <?= csrf_field() ?>
    <button type="submit" class="btn-danger w-full justify-center">Sign out</button>
  </form>
</div>
