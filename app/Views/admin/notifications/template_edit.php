<?php $tpl = $template; ?>
<div class="max-w-2xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/notifications/templates" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>
  <?php if ($tpl['status'] === 'machine_draft'): ?>
    <div class="panel-tint border-amber-400 text-amber-900 text-sm">
      <?= ui_icon('info') ?> <strong><?= t('common.auto.machine_draft') ?></strong> - This template was AI-generated. Review every word before approving for production use with real customers.
    </div>
  <?php endif; ?>
  <form method="POST" action="/notifications/templates/<?= (int)$tpl['id'] ?>" novalidate class="card space-y-4">
    <?= csrf_field() ?>
    <input type="hidden" name="_method" value="PUT">
    <dl class="grid grid-cols-3 gap-4 text-sm mb-2">
      <div><dt class="text-muted">Slug</dt><dd class="font-mono"><?= e($tpl['slug']) ?></dd></div>
      <div><dt class="text-muted">Channel</dt><dd><?= e(ucfirst($tpl['channel'])) ?></dd></div>
      <div><dt class="text-muted">Locale</dt><dd><?= e(strtoupper($tpl['locale_code'])) ?></dd></div>
    </dl>
    <?php if ($tpl['channel'] === 'email'): ?>
      <div>
        <label for="tpl_subject" class="form-label">Subject</label>
        <input type="text" id="tpl_subject" name="subject" value="<?= e($tpl['subject'] ?? '') ?>" class="form-input">
        <p class="text-xs text-muted mt-1">Placeholders: <code>:invoice_number</code>, <code>:amount</code>, <code>:customer_name</code>, <code>:due_date</code></p>
      </div>
    <?php endif; ?>
    <div>
      <label for="tpl_body" class="form-label">
        Body
        <?php if ($tpl['channel'] === 'sms'): ?>
          <span id="sms-count" class="text-xs text-muted ms-2">0 chars</span>
        <?php endif; ?>
      </label>
      <textarea id="tpl_body" name="body" rows="8"
                class="form-input font-mono text-sm"
                <?= $tpl['channel']==='sms' ? 'maxlength="160"' : '' ?>><?= e($tpl['body'] ?? '') ?></textarea>
      <p class="text-xs text-muted mt-1">Placeholders: :customer_name, :amount, :invoice_number, :due_date, :balance</p>
    </div>
    <div>
      <label for="tpl_status" class="form-label"><?= t('common.auto.review_status') ?></label>
      <select id="tpl_status" name="status" class="form-input">
        <option value="machine_draft" <?= $tpl['status']==='machine_draft'?'selected':'' ?>><?= t('common.auto.machine_draft') ?></option>
        <option value="needs_review"  <?= $tpl['status']==='needs_review'?'selected':'' ?>><?= t('common.auto.needs_review') ?></option>
        <option value="approved"      <?= $tpl['status']==='approved'?'selected':'' ?>>Approved</option>
      </select>
    </div>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="/notifications/templates" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
<script>
const body = document.getElementById('tpl_body');
const cnt  = document.getElementById('sms-count');
if (body && cnt) {
  const update = () => {
    const n = body.value.length;
    const segs = n <= 160 ? 1 : Math.ceil(n / 153);
    cnt.textContent = `${n} chars / ${segs} SMS segment${segs>1?'s':''}`;
    cnt.className = 'text-xs ms-2 ' + (n > 160 ? 'text-red-600 font-semibold' : 'text-muted');
  };
  body.addEventListener('input', update);
  update();
}
</script>
