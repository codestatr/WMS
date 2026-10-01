<?php
/**
 * Customer create/edit form
 * Variables: $customer (null for create), $errors, $old, $tenant, $locale
 */
$isEdit = $customer !== null;
$old    = $old ?? ($customer ?? []);
$errors = $errors ?? [];

function custField(string $field, string $type, string $label, array $old, array $errors, array $attrs = []): void {
    $id     = "field-{$field}";
    $errId  = "err-{$field}";
    $hasErr = !empty($errors[$field]);
    $val    = e($old[$field] ?? '');
    echo '<div>';
    echo "<label for=\"{$id}\" class=\"form-label\">{$label}</label>";
    $attrStr = '';
    foreach ($attrs as $k => $v) { $attrStr .= " {$k}=\"" . e($v) . '"'; }
    echo "<input type=\"{$type}\" id=\"{$id}\" name=\"{$field}\" value=\"{$val}\""
       . " class=\"form-input" . ($hasErr ? ' border-red-500' : '') . "\""
       . ($hasErr ? " aria-describedby=\"{$errId}\" aria-invalid=\"true\"" : '')
       . $attrStr . '>';
    if ($hasErr) echo "<p id=\"{$errId}\" class=\"form-error\" role=\"alert\">" . e($errors[$field][0]) . '</p>';
    echo '</div>';
}
?>
<div class="max-w-2xl space-y-6">

  <div class="flex items-center gap-3">
    <a href="<?= $isEdit ? '/customers/' . (int) $customer['id'] : '/customers' ?>"
       class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>

  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?>
        <p>• <?= e($m) ?></p>
      <?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST" action="<?= $isEdit ? '/customers/' . (int) $customer['id'] : '/customers' ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>

    <div class="card space-y-5">
      <h3 class="font-semibold text-base border-b border-surface pb-2">
        <?= te('common.basic_info') ?: 'Basic Information' ?>
      </h3>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php custField('name', 'text', te('auth.register.name'), $old, $errors, ['required' => '', 'autocomplete' => 'name']) ?>

        <div>
          <label for="field-type" class="form-label"><?= te('common.type') ?: 'Type' ?> *</label>
          <select id="field-type" name="type"
                  class="form-input <?= !empty($errors['type']) ? 'border-red-500' : '' ?>" required>
            <?php foreach (['household', 'business', 'institution'] as $t): ?>
              <option value="<?= e($t) ?>" <?= ($old['type'] ?? 'household') === $t ? 'selected' : '' ?>>
                <?= e(ucfirst($t)) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php if (!empty($errors['type'])): ?>
            <p class="form-error" role="alert"><?= e($errors['type'][0]) ?></p>
          <?php endif; ?>
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php custField('email', 'email', te('auth.register.email'), $old, $errors, ['autocomplete' => 'email']) ?>
        <?php custField('phone', 'tel',   te('auth.register.phone'), $old, $errors, ['autocomplete' => 'tel', 'placeholder' => '+254 7XX XXX XXX']) ?>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php custField('alt_phone', 'tel', te('common.alt_phone') ?: 'Alt. Phone', $old, $errors) ?>
        <?php custField('tax_id', 'text', te('common.tax_id') ?: 'Tax ID / KRA PIN', $old, $errors) ?>
      </div>

      <div>
        <label for="field-language" class="form-label"><?= te('common.language') ?: 'Preferred Language' ?></label>
        <select id="field-language" name="language" class="form-input">
          <?php foreach (config('app.supported_locales', ['en','sw']) as $loc): ?>
            <option value="<?= e($loc) ?>" <?= ($old['language'] ?? $locale) === $loc ? 'selected' : '' ?>>
              <?= e(strtoupper($loc)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php if ($isEdit): ?>
        <div>
          <label for="field-status" class="form-label"><?= te('common.status') ?: 'Status' ?></label>
          <select id="field-status" name="status" class="form-input">
            <?php foreach (['pending','active','suspended','closed'] as $s): ?>
              <option value="<?= e($s) ?>" <?= ($old['status'] ?? 'active') === $s ? 'selected' : '' ?>>
                <?= te("status.{$s}") ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div>
        <label for="field-notes" class="form-label"><?= te('common.notes') ?: 'Notes' ?></label>
        <textarea id="field-notes" name="notes" rows="3"
                  class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
      </div>
    </div><!-- /.card -->

    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="<?= $isEdit ? '/customers/' . (int) $customer['id'] : '/customers' ?>"
         class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>

</div>
