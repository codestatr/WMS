<?php /* Platform - global feature flags */ ?>
<div class="space-y-4">
  <div class="flex items-center gap-3">
    <a href="/platform/dashboard" class="text-muted hover:text-base">← Platform</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.feature_flags') ?></h2>
  </div>
  <p class="text-sm text-muted">Global flags (tenant_id = NULL) apply to all tenants unless overridden per-tenant in Settings → Integrations.</p>

  <!-- Set global flag -->
  <div class="card space-y-3">
    <h3 class="font-semibold text-sm">Set / Toggle Global Flag</h3>
    <form method="POST" action="/platform/feature-flags" class="flex flex-wrap gap-3 items-end">
      <?= csrf_field() ?>
      <div class="flex-1 min-w-40"><label class="form-label text-xs"><?= t('common.auto.flag_name') ?></label>
        <input type="text" name="flag" class="form-input" required maxlength="100"
               placeholder="e.g. iot_enabled, epr_module" list="existing-flags">
        <datalist id="existing-flags">
          <?php foreach ($globalFlags as $f): ?><option value="<?= e($f['flag']) ?>"><?php endforeach; ?>
        </datalist></div>
      <div><label class="form-label text-xs">State</label>
        <select name="enabled" class="form-input">
          <option value="1">Enabled</option>
          <option value="0">Disabled</option>
        </select></div>
      <button type="submit" class="btn-primary text-sm"><?= t('common.auto.apply_globally') ?></button>
    </form>
  </div>

  <!-- Flag table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($flags)): ?>
      <div class="p-8 text-center text-muted">No feature flags set.</div>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Flag</th><th>Scope</th><th>Tenant</th><th>State</th><th>Updated</th></tr></thead>
        <tbody>
          <?php foreach ($flags as $f): ?>
            <tr>
              <td class="font-mono text-sm"><?= e($f['flag']) ?></td>
              <td><span class="badge <?= $f['tenant_id']===null?'badge-info':'badge-neutral' ?> text-xs">
                <?= $f['tenant_id']===null?'Global':'Tenant' ?>
              </span></td>
              <td class="text-sm text-muted"><?= e($f['tenant_name']??($f['tenant_id']===null?'All':('#'.$f['tenant_id']))) ?></td>
              <td><span class="badge <?= $f['enabled']?'badge-success':'badge-danger' ?> text-xs">
                <?= $f['enabled']?'ON':'OFF' ?>
              </span></td>
              <td class="text-xs text-muted"><?= e(substr($f['updated_at'],0,16)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
