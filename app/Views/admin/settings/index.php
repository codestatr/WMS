<?php
$tabs = [
    'branding'      => ['icon' => '', 'label' => 'Branding'],
    'billing'       => ['icon' => '', 'label' => 'Billing'],
    'integrations'  => ['icon' => '', 'label' => 'Integrations'],
    'notifications' => ['icon' => '', 'label' => 'Notifications'],
    'content'       => ['icon' => '', 'label' => 'Content'],
    'security'      => ['icon' => '', 'label' => 'Security'],
];
$s = fn(string $k, mixed $d = '') => $settings[$k] ?? $d;
$checked = fn(string $k) => $s($k, '0') === '1';
?>
<div class="space-y-4">
  <h2 class="text-xl font-bold text-brand-800">Settings</h2>

  <!-- Tab bar -->
  <div class="flex gap-1 flex-wrap border-b border-surface">
    <?php foreach ($tabs as $key => ['icon' => $icon, 'label' => $lbl]): ?>
      <a href="/settings?tab=<?= e($key) ?>"
         class="px-4 py-2 text-sm flex items-center gap-1.5
                <?= $tab === $key ? 'border-b-2 border-brand-800 font-semibold text-brand-800 -mb-px bg-white' : 'text-muted hover:text-base' ?>">
        <span aria-hidden="true"><?= $icon ?></span><?= e($lbl) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <form method="POST" action="/settings" class="space-y-4" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="tab" value="<?= e($tab) ?>">

    <?php if ($tab === 'branding'): ?>
      <div class="card space-y-4">
        <h3 class="font-semibold">Branding</h3>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="form-label">Product / Company Name</label>
            <input type="text" name="product_name" value="<?= e($s('product_name')) ?>" class="form-input" maxlength="100">
          </div>
          <div>
            <label class="form-label">Brand Colour (hex)</label>
            <div class="flex gap-2">
              <input type="color" name="primary_color" value="<?= e($s('primary_color', theme_color('sidebar-bg'))) ?>" class="h-10 w-14 rounded border border-surface cursor-pointer">
              <input type="text" value="<?= e($s('primary_color', theme_color('sidebar-bg'))) ?>" class="form-input font-mono" maxlength="7" readonly id="color_preview">
            </div>
          </div>
          <div>
            <label class="form-label">Default Language</label>
            <select name="default_locale" class="form-input">
              <?php foreach ($locales as $l): ?>
                <option value="<?= e($l['code']) ?>" <?= $s('default_locale','en')===$l['code']?'selected':'' ?>><?= e($l['name_en']) ?> (<?= e($l['code']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="form-label">Timezone</label>
            <select name="timezone" class="form-input">
              <?php foreach ($timezones as $tz): ?>
                <option value="<?= e($tz) ?>" <?= $s('timezone','UTC')===$tz?'selected':'' ?>><?= e($tz) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
          <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input type="checkbox" name="footer_credit_visible" value="1" <?= $checked('footer_credit_visible') || $s('footer_credit_visible','1')==='1' ? 'checked' : '' ?>>
            Show footer credit
        </label>
      </div>

    <?php elseif ($tab === 'billing'): ?>
      <div class="card space-y-4">
        <h3 class="font-semibold">Billing Defaults</h3>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
          <div><label class="form-label">Currency Code</label><input type="text" name="currency_code" value="<?= e($s('currency_code','KES')) ?>" class="form-input" maxlength="3" placeholder="KES"></div>
          <div><label class="form-label">Invoice Prefix</label><input type="text" name="invoice_prefix" value="<?= e($s('invoice_prefix','INV')) ?>" class="form-input" maxlength="20"></div>
          <div><label class="form-label">Default Tax Rate (%)</label><input type="number" name="default_tax_rate" value="<?= e($s('default_tax_rate','16')) ?>" class="form-input" min="0" max="100" step="0.01"></div>
          <div><label class="form-label">Grace Days (overdue)</label><input type="number" name="grace_days" value="<?= e($s('grace_days','7')) ?>" class="form-input" min="0" max="90"></div>
        </div>
        <div>
          <label class="flex items-center gap-2 text-sm cursor-pointer mb-3">
            <input type="checkbox" name="dunning_enabled" value="1" <?= $checked('dunning_enabled')?'checked':'' ?>>
            Enable automatic dunning (overdue SMS/email reminders)
          </label>
          <div class="grid grid-cols-3 gap-3">
            <?php foreach ([1,2,3] as $i): ?>
              <div><label class="form-label text-xs">Dunning day <?= $i ?></label><input type="number" name="dunning_day_<?= $i ?>" value="<?= e($s("dunning_day_{$i}", $i*7)) ?>" class="form-input" min="1"></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

    <?php elseif ($tab === 'integrations'): ?>
      <div class="space-y-4">
        <!-- M-Pesa -->
        <div class="card space-y-3">
          <h3 class="font-semibold text-sm flex items-center gap-2"><?= ui_icon('wallet') ?> M-Pesa / Daraja</h3>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div><label class="form-label text-xs">Environment</label>
              <select name="mpesa_env" class="form-input">
                <option value="sandbox"    <?= $s('mpesa_env','sandbox')==='sandbox'?'selected':'' ?>>Sandbox</option>
                <option value="production" <?= $s('mpesa_env')==='production'?'selected':'' ?>>Production</option>
              </select></div>
            <div><label class="form-label text-xs">Shortcode (till/paybill)</label><input type="text" name="mpesa_shortcode" value="<?= e($s('mpesa_shortcode')) ?>" class="form-input"></div>
            <div><label class="form-label text-xs">STK transaction type</label>
              <select name="mpesa_transaction_type" class="form-input">
                <option value="CustomerPayBillOnline" <?= $s('mpesa_transaction_type','CustomerPayBillOnline')==='CustomerPayBillOnline'?'selected':'' ?>>Paybill</option>
                <option value="CustomerBuyGoodsOnline" <?= $s('mpesa_transaction_type')==='CustomerBuyGoodsOnline'?'selected':'' ?>>Till / Buy Goods</option>
              </select></div>
            <?php foreach ([
              'mpesa_consumer_key' => 'Consumer key',
              'mpesa_consumer_secret' => 'Consumer secret',
              'mpesa_passkey' => 'Lipa Na M-Pesa passkey',
              'mpesa_initiator_name' => 'B2C initiator name',
              'mpesa_initiator_password' => 'B2C initiator password',
            ] as $secretKey => $secretLabel): ?>
              <div>
                <label class="form-label text-xs"><?= e($secretLabel) ?></label>
                <input type="password" name="<?= e($secretKey) ?>" value="" class="form-input" autocomplete="new-password" placeholder="<?= !empty($secretStatus[$secretKey]) ? 'Configured; leave blank to keep' : 'Enter value' ?>">
              </div>
            <?php endforeach; ?>
          </div>
          <p class="text-xs text-muted">Credentials are encrypted per tenant. B2C operations also require the Safaricom certificate installed under <code>storage/certs/</code>.</p>
        </div>
        <!-- SMS -->
        <div class="card space-y-3">
          <h3 class="font-semibold text-sm"><?= ui_icon('message') ?> SMS Provider</h3>
          <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div><label class="form-label text-xs">Provider</label>
              <select name="sms_provider" class="form-input">
                <option value="africas_talking" <?= $s('sms_provider','africas_talking')==='africas_talking'?'selected':'' ?>>Africa's Talking</option>
                <option value="generic_http" <?= $s('sms_provider')==='generic_http'?'selected':'' ?>>Generic HTTP</option>
              </select></div>
            <div><label class="form-label text-xs">Username</label><input type="text" name="sms_username" value="<?= e($s('sms_username')) ?>" class="form-input"></div>
            <div><label class="form-label text-xs">Sender ID</label><input type="text" name="sms_sender_id" value="<?= e($s('sms_sender_id')) ?>" class="form-input" maxlength="11"></div>
            <div><label class="form-label text-xs">Environment</label>
              <select name="sms_env" class="form-input">
                <option value="sandbox"    <?= $s('sms_env','sandbox')==='sandbox'?'selected':'' ?>>Sandbox</option>
                <option value="production" <?= $s('sms_env')==='production'?'selected':'' ?>>Production</option>
              </select></div>
          </div>
        </div>
        <!-- USSD -->
        <div class="card space-y-3">
          <h3 class="font-semibold text-sm"><?= ui_icon('signal') ?> USSD</h3>
          <div class="grid grid-cols-2 gap-3">
            <div><label class="form-label text-xs">Provider</label>
              <select name="ussd_provider" class="form-input">
                <option value="africas_talking" <?= $s('ussd_provider','africas_talking')==='africas_talking'?'selected':'' ?>>Africa's Talking</option>
                <option value="generic" <?= $s('ussd_provider')==='generic'?'selected':'' ?>>Generic</option>
              </select></div>
            <div><label class="form-label text-xs">USSD Service Code</label><input type="text" name="ussd_service_code" value="<?= e($s('ussd_service_code','*XXX#')) ?>" class="form-input" maxlength="20"></div>
          </div>
        </div>
        <!-- KRA eTIMS -->
        <div class="card space-y-3">
          <h3 class="font-semibold text-sm">KRA eTIMS - Kenya</h3>
          <p class="text-xs text-muted">[VERIFY] credentials with KRA eTIMS developer portal before switching to production.</p>
          <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
            <div><label class="form-label text-xs">Device Serial</label><input type="text" name="kra_etims_device_serial" value="<?= e($s('kra_etims_device_serial')) ?>" class="form-input" maxlength="50"></div>
            <div><label class="form-label text-xs">Taxpayer PIN (KRA)</label><input type="text" name="kra_etims_taxpayer_pin" value="<?= e($s('kra_etims_taxpayer_pin')) ?>" class="form-input" maxlength="20"></div>
            <div><label class="form-label text-xs">Private Key Path (server)</label><input type="text" name="kra_etims_private_key_path" value="<?= e($s('kra_etims_private_key_path')) ?>" class="form-input" placeholder="/var/secrets/kra.pem"></div>
          </div>
          <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input type="checkbox" name="kra_etims_sandbox" value="1" <?= $checked('kra_etims_sandbox') || $s('kra_etims_sandbox','1')==='1' ? 'checked' : '' ?>>
            Use sandbox (test mode)
          </label>
        </div>
        <!-- Dumping alert -->
        <div class="card space-y-2">
          <h3 class="font-semibold text-sm"><?= ui_icon('bell') ?> Dumping Alert</h3>
          <div><label class="form-label text-xs">Alert Email (notified on new dumping reports)</label><input type="email" name="dumping_alert_email" value="<?= e($s('dumping_alert_email')) ?>" class="form-input" maxlength="254"></div>
        </div>
      </div>

    <?php elseif ($tab === 'notifications'): ?>
      <div class="card space-y-4">
        <h3 class="font-semibold">Notification Channels</h3>
        <p class="text-sm text-muted">Toggle which channels are active for each event type.</p>
        <table class="table-brand">
          <thead><tr><th>Event</th><th class="text-center">Email</th><th class="text-center">SMS</th></tr></thead>
          <tbody>
            <?php foreach ([
              'invoice'  => 'Invoice sent/overdue',
              'payment'  => 'Payment received',
              'schedule' => 'Collection reminder',
              'ticket'   => 'Support ticket update',
            ] as $key => $label): ?>
              <tr>
                <td class="text-sm"><?= e($label) ?></td>
                <td class="text-center"><input type="checkbox" name="notify_<?= e($key) ?>_email" value="1" <?= $checked("notify_{$key}_email")?'checked':'' ?>></td>
                <td class="text-center"><input type="checkbox" name="notify_<?= e($key) ?>_sms" value="1" <?= $checked("notify_{$key}_sms")?'checked':'' ?>></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    <?php elseif ($tab === 'content'): ?>
      <div class="card space-y-4">
        <h3 class="font-semibold">Public Content</h3>
        <div>
          <label class="form-label">Privacy Policy (HTML)</label>
          <textarea name="privacy_policy_html" rows="10" class="form-input font-mono text-xs"><?= e($s('privacy_policy_html')) ?></textarea>
        </div>
        <div>
          <label class="form-label">Terms of Service (HTML)</label>
          <textarea name="terms_html" rows="10" class="form-input font-mono text-xs"><?= e($s('terms_html')) ?></textarea>
        </div>
        <div>
          <label class="form-label">USSD Service Code</label>
          <input type="text" name="ussd_service_code" value="<?= e($s('ussd_service_code','*XXX#')) ?>" class="form-input w-40" maxlength="20">
          <p class="text-xs text-muted mt-1">Shown in public help text and SMS replies.</p>
        </div>
      </div>

    <?php elseif ($tab === 'security'): ?>
      <div class="card space-y-4">
        <h3 class="font-semibold">Security Policy</h3>
        <label class="flex items-center gap-2 text-sm cursor-pointer">
          <input type="checkbox" name="require_2fa" value="1" <?= $checked('require_2fa')?'checked':'' ?>>
          Require 2FA for all admin users
        </label>
        <div class="grid grid-cols-2 gap-4">
          <div><label class="form-label">Session Timeout (minutes)</label><input type="number" name="session_timeout_minutes" value="<?= e($s('session_timeout_minutes','480')) ?>" class="form-input" min="5" max="10080"></div>
          <div><label class="form-label">Minimum Password Length</label><input type="number" name="min_password_length" value="<?= e($s('min_password_length','8')) ?>" class="form-input" min="8" max="128"></div>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($gate?->allows('settings.manage')): ?>
      <div class="flex justify-end gap-3">
        <button type="submit" class="btn-primary">Save <?= e($tabs[$tab]['label'] ?? 'Settings') ?></button>
      </div>
    <?php endif; ?>
  </form>
  <?php if ($tab === 'branding' && $gate?->allows('settings.manage')): ?>
    <form method="POST" action="/settings/logo" class="card space-y-3" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <h3 class="font-semibold">Company logo</h3>
      <?php if ($s('logo_path')): ?>
        <img src="<?= e(tenant_logo_url($tenant)) ?>" alt="Current logo" class="h-12 w-auto object-contain">
      <?php endif; ?>
      <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="text-sm" required>
      <p class="text-xs text-muted">Max 500 KB. PNG, JPG, or WebP.</p>
      <div class="flex justify-end"><button type="submit" class="btn-primary">Upload logo</button></div>
    </form>
  <?php endif; ?>
</div>
<script>
const colorInput = document.querySelector('input[type="color"][name="primary_color"]');
const preview    = document.getElementById('color_preview');
if (colorInput && preview) {
  colorInput.addEventListener('input', () => { preview.value = colorInput.value; });
}
</script>
