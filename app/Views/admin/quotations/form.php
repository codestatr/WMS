<div class="max-w-3xl space-y-5">
  <div class="flex items-center gap-3">
    <a href="/quotations" class="text-muted hover:text-base">←</a>
    <div><h2 class="text-xl font-bold text-brand-800">New quotation</h2><p class="text-sm text-muted">Create a quote for anyone with an email address. No customer account is required.</p></div>
  </div>
  <form method="POST" action="/quotations" id="quotation-form" class="space-y-4">
    <?= csrf_field() ?>
    <section class="card space-y-4">
      <h3 class="font-semibold">Recipient</h3>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div><label for="prospect_name" class="form-label">Name *</label><input id="prospect_name" name="prospect_name" class="form-input" maxlength="200" required></div>
        <div><label for="prospect_email" class="form-label">Email *</label><input id="prospect_email" name="prospect_email" type="email" class="form-input" maxlength="254" required></div>
        <div><label for="valid_until" class="form-label">Valid until</label><input id="valid_until" name="valid_until" type="date" class="form-input"></div>
      </div>
    </section>

    <section class="card space-y-4">
      <div class="flex items-center justify-between gap-3"><h3 class="font-semibold">Line items</h3><button type="button" id="add-quote-line" class="btn-secondary text-xs">+ Add line</button></div>
      <div class="grid grid-cols-12 gap-2 text-xs text-muted px-1"><div class="col-span-5">Description</div><div class="col-span-2">Quantity</div><div class="col-span-3">Unit price (<?= e($currency) ?>)</div><div class="col-span-2">Action</div></div>
      <div id="quote-lines" class="space-y-2">
        <div class="quote-line grid grid-cols-12 gap-2 items-center">
          <div class="col-span-5"><input name="lines[0][description]" class="form-input text-sm" placeholder="Service or product" maxlength="300" required></div>
          <div class="col-span-2"><input name="lines[0][quantity]" type="number" min="0.001" step="0.001" value="1" class="form-input text-sm" required></div>
          <div class="col-span-3"><input name="lines[0][unit_price]" type="number" min="0" step="0.01" class="form-input text-sm" placeholder="0.00" required></div>
          <div class="col-span-2"><button type="button" class="remove-quote-line btn-secondary text-xs">Remove</button></div>
        </div>
      </div>
      <div><label for="message" class="form-label">Note for the recipient (optional)</label><textarea id="message" name="message" class="form-input" rows="3" maxlength="3000" placeholder="Scope, terms, or additional information"></textarea></div>
    </section>

    <div class="flex gap-3"><button type="submit" class="btn-primary">Save quotation</button><a href="/quotations" class="btn-secondary">Cancel</a></div>
  </form>
</div>
<script>
(function () {
  const container = document.getElementById('quote-lines');
  let nextIndex = 1;
  document.getElementById('add-quote-line')?.addEventListener('click', function () {
    const row = document.createElement('div');
    row.className = 'quote-line grid grid-cols-12 gap-2 items-center';
    row.innerHTML = `<div class="col-span-5"><input name="lines[${nextIndex}][description]" class="form-input text-sm" placeholder="Service or product" maxlength="300" required></div>
      <div class="col-span-2"><input name="lines[${nextIndex}][quantity]" type="number" min="0.001" step="0.001" value="1" class="form-input text-sm" required></div>
      <div class="col-span-3"><input name="lines[${nextIndex}][unit_price]" type="number" min="0" step="0.01" class="form-input text-sm" placeholder="0.00" required></div>
      <div class="col-span-2"><button type="button" class="remove-quote-line btn-secondary text-xs">Remove</button></div>`;
    container.appendChild(row);
    nextIndex++;
  });
  container.addEventListener('click', function (event) {
    if (event.target.closest('.remove-quote-line') && container.querySelectorAll('.quote-line').length > 1) {
      event.target.closest('.quote-line').remove();
    }
  });
})();
</script>
