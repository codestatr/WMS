<?php
/**
 * USSD Simulator - phone-screen UI that drives the real USSD endpoint.
 * The simulator calls POST /ussd/{provider} on the same server so it
 * exercises the exact production code path - no mock shortcuts.
 */
?>
<div class="max-w-4xl space-y-5">
  <header class="border-b border-surface pb-3">
    <h1 class="text-xl font-semibold tracking-tight text-gray-900"><?= t('common.auto.ussd_simulator') ?></h1>
    <p class="mt-1 text-sm leading-relaxed text-gray-600">Configure the session and send replies through the live USSD endpoint.</p>
  </header>
  <div class="grid gap-6 lg:grid-cols-2">
    <section aria-labelledby="ussd-settings-heading">
      <h2 id="ussd-settings-heading" class="mb-3 text-sm font-semibold tracking-tight text-gray-900"><?= t('common.auto.session_settings') ?></h2>
      <form id="ussd-form" class="space-y-3">
        <div>
          <label class="form-label text-xs"><?= t('common.auto.phone_number') ?></label>
          <input type="text" id="phone_number" class="form-input" value="+254700000000">
        </div>
        <div>
          <label class="form-label text-xs">Provider</label>
          <input type="text" id="provider" class="form-input" value="africas_talking">
        </div>
        <div>
          <label class="form-label text-xs"><?= t('common.auto.session_id') ?></label>
          <input type="text" id="session_id" class="form-input" value="<?= bin2hex(random_bytes(8)) ?>">
        </div>
        <div>
          <label class="form-label text-xs"><?= t('common.auto.service_code') ?></label>
          <input type="text" id="service_code" class="form-input" value="*384*123#">
        </div>
      </form>
    </section>
    <section aria-labelledby="ussd-preview-heading" class="lg:border-s border-surface lg:ps-6">
      <div class="mx-auto w-full max-w-sm" role="region" aria-label="USSD session preview">
        <div class="mb-2 flex items-center justify-between gap-3">
          <h2 id="ussd-preview-heading" class="text-sm font-semibold tracking-tight text-gray-900"><?= t('common.auto.session_preview') ?></h2>
          <span class="text-xs text-gray-500"><?= t('common.auto.live_endpoint') ?></span>
        </div>
        <div class="flex min-h-[420px] flex-col border border-surface bg-surface">
          <div class="border-b border-surface px-3 py-2 text-xs font-medium uppercase tracking-wider text-gray-500"><?= t('common.auto.ussd_response') ?></div>
          <div class="flex flex-1 flex-col justify-end p-3">
            <div id="ussd-screen" class="hidden flex-col gap-3 border-t border-surface pt-3">
              <pre id="ussd-text" class="whitespace-pre-wrap text-sm leading-relaxed text-gray-900"></pre>
              <input type="text" id="ussd-input" class="form-input" placeholder="Enter a reply" aria-label="USSD reply">
              <div class="flex justify-end gap-2">
                <button type="button" id="btn-cancel" class="btn-secondary">Cancel</button>
                <button type="button" id="btn-send" class="btn-primary">Send</button>
              </div>
            </div>
          </div>
        </div>
      </div>
  </div>
</div>
<script>
    // Inject locale preference so simulator respects language selection
    const form = document.getElementById('ussd-form');
    const screen = document.getElementById('ussd-screen');
    const textOut = document.getElementById('ussd-text');
    const textIn = document.getElementById('ussd-input');
    const btnSend = document.getElementById('btn-send');
    const btnCancel = document.getElementById('btn-cancel');

    function sendUssd(text) {
        const provider = document.getElementById('provider').value;
        const phone = document.getElementById('phone_number').value;
        const sessionId = document.getElementById('session_id').value;
        const serviceCode = document.getElementById('service_code').value;
        
        fetch(`${window.WMS.baseUrl}/ussd/${provider}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                phoneNumber: phone,
                sessionId: sessionId,
                serviceCode: serviceCode,
                text: text
            })
        }).then(r => r.text()).then(res => {
            let display = res;
            if (display.startsWith('CON ')) display = display.substring(4);
            if (display.startsWith('END ')) {
                display = display.substring(4);
                textIn.style.display = 'none';
                btnSend.style.display = 'none';
                btnCancel.textContent = 'Dismiss';
            } else {
                textIn.style.display = 'block';
                btnSend.style.display = 'block';
                btnCancel.textContent = 'Cancel';
                textIn.value = '';
                textIn.focus();
            }
            textOut.textContent = display;
            screen.classList.remove('hidden');
            screen.classList.add('flex');
        });
    }

    btnSend.addEventListener('click', () => {
        const text = textIn.value;
        sendUssd(text);
    });

    btnCancel.addEventListener('click', () => {
        screen.classList.add('hidden');
        screen.classList.remove('flex');
        document.getElementById('session_id').value = Math.random().toString(36).substring(2, 10);
    });

    // Initial dial
    setTimeout(() => {
        sendUssd('');
    }, 500);
</script>
