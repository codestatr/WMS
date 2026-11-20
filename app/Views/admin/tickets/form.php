<?php $errors = $errors ?? []; $old = $old ?? []; ?>
<div class="max-w-xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="/tickets" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.new_ticket') ?></h2>
  </div>
  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?><p>• <?= e($m) ?></p><?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="POST" action="/tickets" novalidate class="card space-y-4">
    <?= csrf_field() ?>
    <div>
      <label for="subject" class="form-label">Subject *</label>
      <input type="text" id="subject" name="subject" value="<?= e($old['subject']??'') ?>"
             class="form-input <?= !empty($errors['subject'])?'border-red-500':'' ?>" required>
      <?php if (!empty($errors['subject'])): ?><p class="form-error"><?= e($errors['subject'][0]) ?></p><?php endif; ?>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div>
        <label for="category" class="form-label">Category *</label>
        <select id="category" name="category" class="form-input" required>
          <?php foreach ($categories as $c): ?>
            <option value="<?= e($c) ?>" <?= ($old['category']??'')===$c?'selected':'' ?>><?= e(ucfirst($c)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="priority" class="form-label">Priority *</label>
        <select id="priority" name="priority" class="form-input" required>
          <?php foreach ($priorities as $p): ?>
            <option value="<?= e($p) ?>" <?= ($old['priority']??'medium')===$p?'selected':'' ?>><?= e(ucfirst($p)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div>
      <label for="customer_id" class="form-label">Customer ID (optional)</label>
      <input type="number" id="customer_id" name="customer_id" value="<?= e($old['customer_id']??'') ?>" class="form-input" min="1">
    </div>
    <div>
      <label for="body" class="form-label"><?= t('common.auto.initial_message') ?></label>
      <textarea id="body" name="body" rows="4" class="form-input"><?= e($old['body']??'') ?></textarea>
    </div>
    <div class="flex gap-3">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="/tickets" class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>
