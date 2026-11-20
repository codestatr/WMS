<div class="space-y-5">
  <div class="flex items-center justify-between">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.platform_subscription_billing') ?></h2>
    <a href="/platform/dashboard" class="btn-secondary"><?= t('common.auto.platform_dashboard') ?></a>
  </div>
  <p class="text-sm text-muted">Set a monthly price in the tenant currency. Due invoices are generated when this page is opened. Payment collection is recorded manually.</p>

  <form method="POST" action="/platform/billing/subscription" class="card grid gap-3 md:grid-cols-4 items-end">
    <?= csrf_field() ?>
    <div><label class="form-label">Tenant</label>
      <select name="tenant_id" class="form-input" required>
        <option value=""><?= t('common.auto.choose_tenant') ?></option>
        <?php foreach ($tenants as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?> (<?= e($t['currency_code'] ?: 'KES') ?>)</option><?php endforeach; ?>
      </select>
    </div>
    <div><label class="form-label">Monthly amount (minor units)</label><input type="number" name="amount_minor" min="0" step="1" class="form-input" required></div>
    <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" checked> Active</label>
    <button class="btn-primary"><?= t('common.auto.save_subscription') ?></button>
  </form>

  <section class="card overflow-x-auto">
    <h3 class="font-semibold mb-3"><?= t('common.auto.configured_subscriptions') ?></h3>
    <table class="table w-full text-sm"><thead><tr><th>Tenant</th><th><?= t('common.auto.monthly_amount') ?></th><th><?= t('common.auto.next_invoice') ?></th><th>Status</th></tr></thead><tbody>
      <?php foreach ($subscriptions as $s): ?><tr><td><?= e($s['tenant_name']) ?></td><td><?= e($s['currency_code']) ?> <?= number_format(((int)$s['amount_minor'])/100,2) ?></td><td><?= e($s['next_invoice_date']) ?></td><td><?= (int)$s['is_active'] ? 'Active' : 'Paused' ?></td></tr><?php endforeach; ?>
      <?php if (!$subscriptions): ?><tr><td colspan="4" class="text-muted py-4">No subscriptions configured.</td></tr><?php endif; ?>
    </tbody></table>
  </section>

  <section class="card overflow-x-auto">
    <h3 class="font-semibold mb-3">Invoices</h3>
    <table class="table w-full text-sm"><thead><tr><th>Tenant</th><th>Period</th><th>Due</th><th>Amount</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($invoices as $i): ?><tr><td><?= e($i['tenant_name']) ?></td><td><?= e($i['period_start']) ?> – <?= e($i['period_end']) ?></td><td><?= e($i['due_date']) ?></td><td><?= e($i['currency_code']) ?> <?= number_format(((int)$i['amount_minor'])/100,2) ?></td><td><?= e(ucfirst($i['status'])) ?><?= !empty($i['payment_reference']) ? ' · '.e($i['payment_reference']) : '' ?></td><td><?php if ($i['status']==='unpaid'): ?><form method="POST" action="/platform/billing/invoices/<?= (int)$i['id'] ?>/paid" class="flex gap-1"><?= csrf_field() ?><input name="payment_reference" required maxlength="150" class="form-input text-xs" placeholder="Payment reference"><button class="btn-secondary text-xs"><?= t('common.auto.mark_paid') ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
      <?php if (!$invoices): ?><tr><td colspan="6" class="text-muted py-4">No invoices generated.</td></tr><?php endif; ?>
    </tbody></table>
  </section>
</div>
