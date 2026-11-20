<?php $errors = $errors ?? []; ?>
<div class="max-w-2xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/invoices" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.new_invoice') ?></h2>
  </div>
  <form method="POST" action="/invoices" id="invoice-form" novalidate>
    <?= csrf_field() ?>
    <div class="card space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label for="customer_id" class="form-label">Customer ID *</label>
          <input type="number" id="customer_id" name="customer_id" value="<?= e($customerId ?: '') ?>"
                 class="form-input" required min="1">
        </div>
        <div>
          <label for="due_date" class="form-label">Due Date</label>
          <input type="date" id="due_date" name="due_date"
                 value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" class="form-input">
        </div>
      </div>

      <!-- Line items (added dynamically) -->
      <div>
        <div class="flex items-center justify-between mb-2">
          <h3 class="font-semibold text-sm"><?= t('common.auto.line_items') ?></h3>
          <button type="button" id="add-line" class="btn-secondary text-xs">+ Add Line</button>
        </div>
        <div id="lines-container" class="space-y-2">
          <!-- Template row (hidden, cloned by JS) -->
          <div class="line-row grid grid-cols-12 gap-2 items-end template hidden">
            <div class="col-span-5"><input type="text" name="lines[0][description]" placeholder="Description" class="form-input text-sm" required></div>
            <div class="col-span-2"><input type="number" name="lines[0][quantity]" value="1" min="0.001" step="0.001" class="form-input text-sm"></div>
            <div class="col-span-3"><input type="number" name="lines[0][unit_price_minor]" placeholder="Minor units" min="0" step="1" class="form-input text-sm" required></div>
            <div class="col-span-1">
              <select name="lines[0][tax_rate_id]" class="form-input text-xs">
                <option value="">No tax</option>
                <?php foreach ($taxRates as $r): ?>
                  <option value="<?= (int)$r['id'] ?>"><?= e($r['name']) ?> (<?= e($r['rate_pct']) ?>%)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-span-1"><button type="button" class="remove-line text-red-500 hover:text-red-700 w-full" aria-label="Remove"><?= ui_icon('close') ?></button></div>
          </div>
        </div>
        <input type="hidden" id="lines-json" name="lines">
      </div>
    </div>
    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= t('common.auto.create_invoice') ?></button>
      <a href="/invoices" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
<script>
let lineCount = 0;
const container = document.getElementById('lines-container');
const template  = container.querySelector('.template');

function addLine() {
  const row = template.cloneNode(true);
  row.classList.remove('template','hidden');
  row.querySelectorAll('[name]').forEach(el => {
    el.name = el.name.replace('[0]', `[${lineCount}]`);
  });
  row.querySelector('.remove-line')?.addEventListener('click', () => row.remove());
  container.appendChild(row);
  lineCount++;
}

document.getElementById('add-line')?.addEventListener('click', addLine);
addLine(); // Start with one line

document.getElementById('invoice-form')?.addEventListener('submit', (e) => {
  // Serialize lines to JSON for server
  const lines = [];
  container.querySelectorAll('.line-row:not(.template)').forEach(row => {
    lines.push({
      description:      row.querySelector('[name*="description"]')?.value || '',
      quantity:         parseFloat(row.querySelector('[name*="quantity"]')?.value || '1'),
      unit_price_minor: parseInt(row.querySelector('[name*="unit_price_minor"]')?.value || '0', 10),
      tax_rate_id:      row.querySelector('[name*="tax_rate_id"]')?.value || null,
    });
  });
  document.getElementById('lines-json').value = JSON.stringify(lines);
});
</script>
