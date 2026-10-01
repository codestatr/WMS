<?php
/**
 * USSD Simulator - phone-screen UI that drives the real USSD endpoint.
 * The simulator calls POST /ussd/{provider} on the same server so it
 * exercises the exact production code path - no mock shortcuts.
 */
?>
<div class="max-w-4xl space-y-6">
  <h2 class="text-xl font-bold text-brand-800">USSD Simulator</h2>
  <div class="flex gap-6">
    <div class="w-1/2">
      <h3 class="font-semibold mb-4">Simulator Settings</h3>
      <form id="ussd-form" class="space-y-4">
        <div>
          <label class="form-label text-xs">Phone Number</label>
          <input type="text" id="phone_number" class="form-input" value="+254700000000">
        </div>
        <div>
          <label class="form-label text-xs">Provider</label>
          <input type="text" id="provider" class="form-input" value="africas_talking">
        </div>
        <div>
          <label class="form-label text-xs">Session ID</label>
          <input type="text" id="session_id" class="form-input" value="<?= bin2hex(random_bytes(8)) ?>">
        </div>
        <div>
          <label class="form-label text-xs">Service Code</label>
          <input type="text" id="service_code" class="form-input" value="*384*123#">
        </div>
      </form>
    </div>
    <div class="w-1/2 flex justify-center">
      <div class="relative w-[320px] h-[650px] bg-gray-900 rounded-[3.5rem] shadow-[0_25px_50px_-12px_rgba(0,0,0,0.5),inset_0_0_0_1px_rgba(255,255,255,0.1)] p-[12px] flex flex-col" role="region" aria-label="USSD phone simulator">
        
        <!-- Hardware Buttons -->
        <div class="absolute -left-[3px] top-[120px] w-[3px] h-[30px] bg-gray-700 rounded-l-md border border-gray-600 border-r-0"></div>
        <div class="absolute -left-[3px] top-[170px] w-[3px] h-[55px] bg-gray-700 rounded-l-md border border-gray-600 border-r-0"></div>
        <div class="absolute -left-[3px] top-[240px] w-[3px] h-[55px] bg-gray-700 rounded-l-md border border-gray-600 border-r-0"></div>
        <div class="absolute -right-[3px] top-[190px] w-[3px] h-[85px] bg-gray-700 rounded-r-md border border-gray-600 border-l-0"></div>
        
        <!-- Phone Screen -->
        <div class="relative flex-1 bg-white rounded-[2.8rem] overflow-hidden flex flex-col border border-gray-900 ring-1 ring-black">
            
            <!-- Dynamic Island -->
            <div class="absolute top-2.5 left-1/2 -translate-x-1/2 w-[110px] h-[32px] bg-black rounded-full z-20 flex items-center justify-between px-3 shadow-sm">
                <!-- Camera Lens -->
                <div class="w-3 h-3 rounded-full bg-gray-800 flex items-center justify-center">
                   <div class="w-1 h-1 rounded-full bg-blue-500 opacity-50 blur-[1px]"></div>
                </div>
                <!-- Sensor -->
                <div class="w-2.5 h-2.5 rounded-full bg-gray-800"></div>
            </div>

            <!-- Status Bar -->
            <div class="h-14 bg-white flex items-center justify-between px-6 pt-3 text-[11px] font-bold text-gray-800 z-10 relative">
                <span>9:41</span>
                <div class="flex space-x-1.5 items-center tracking-tighter">
                    <span class="flex items-center gap-1"><?= ui_icon('signal') ?> <?= ui_icon('battery') ?></span>
                </div>
            </div>
            
            <!-- App Content Area (USSD Dialog) -->
            <div class="flex-1 bg-gradient-to-br from-gray-100 to-gray-200 flex flex-col justify-end p-4 pb-14 relative z-0 bg-[url('https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?q=80&w=2564&auto=format&fit=crop')] bg-cover bg-center">
                <div id="ussd-screen" class="bg-white/95 backdrop-blur-md shadow-2xl rounded-3xl p-5 hidden flex-col border border-white/40">
                    <pre id="ussd-text" class="text-[14px] font-semibold font-sans whitespace-pre-wrap mb-4 text-gray-800 leading-snug"></pre>
                    <input type="text" id="ussd-input" class="w-full text-base font-medium border-b-2 border-blue-500/50 focus:outline-none focus:border-blue-600 pb-1 mb-4 bg-transparent text-center placeholder-gray-400" placeholder="Reply...">
                    <div class="flex justify-between gap-3 mt-1">
                        <button type="button" id="btn-cancel" class="flex-1 text-sm text-red-500 font-bold py-2.5 bg-red-50 rounded-xl hover:bg-red-100 transition-colors">Cancel</button>
                        <button type="button" id="btn-send" class="flex-1 text-sm text-blue-600 font-bold py-2.5 bg-blue-50 rounded-xl hover:bg-blue-100 transition-colors">Send</button>
                    </div>
                </div>
            </div>

            <!-- Home Indicator -->
            <div class="absolute bottom-2 left-1/2 -translate-x-1/2 w-[120px] h-[5px] bg-white rounded-full z-20 drop-shadow-md"></div>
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
