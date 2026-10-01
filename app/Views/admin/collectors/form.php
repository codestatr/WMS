<?php $isEdit = isset($collector) && $collector !== null; ?>
<div class="max-w-2xl space-y-4">
  <div class="flex items-center gap-3">
    <a href="<?= $isEdit ? '/collectors/'.e($collector['id']) : '/collectors' ?>" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>

  <form method="POST" action="<?= $isEdit ? '/collectors/'.e($collector['id']) : '/collectors' ?>" class="card space-y-4" novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>

    <!-- Name -->
    <div>
      <label for="name" class="form-label">Full Name <span class="text-red-500">*</span></label>
      <input type="text" id="name" name="name"
             value="<?= e($old['name'] ?? '') ?>"
             class="form-input <?= isset($errors['name']) ? 'border-red-500' : '' ?>"
             required maxlength="150">
      <?php if (!empty($errors['name'])): ?>
        <p class="text-red-600 text-xs mt-1"><?= e($errors['name'][0]) ?></p>
      <?php endif; ?>
    </div>

    <!-- Phone + Alt Phone -->
    <div class="grid grid-cols-2 gap-4">
      <div>
        <label for="phone" class="form-label">Phone (E.164) <span class="text-red-500">*</span></label>
        <input type="tel" id="phone" name="phone"
               value="<?= e($old['phone'] ?? '') ?>"
               class="form-input <?= isset($errors['phone']) ? 'border-red-500' : '' ?>"
               required placeholder="+254700000000">
        <?php if (!empty($errors['phone'])): ?>
          <p class="text-red-600 text-xs mt-1"><?= e($errors['phone'][0]) ?></p>
        <?php endif; ?>
      </div>
      <div>
        <label for="alt_phone" class="form-label">Alt. Phone</label>
        <input type="tel" id="alt_phone" name="alt_phone"
               value="<?= e($old['alt_phone'] ?? '') ?>" class="form-input" placeholder="+254…">
      </div>
    </div>

    <!-- National ID + Email -->
    <div class="grid grid-cols-2 gap-4">
      <div>
        <label for="national_id" class="form-label">National ID</label>
        <input type="text" id="national_id" name="national_id"
               value="<?= e($old['national_id'] ?? '') ?>" class="form-input" maxlength="50">
        <p class="text-xs text-muted mt-1">Stored for verification purposes. [VERIFY] local data protection requirements.</p>
      </div>
      <div>
        <label for="email" class="form-label">Email</label>
        <input type="email" id="email" name="email"
               value="<?= e($old['email'] ?? '') ?>" class="form-input" maxlength="254">
      </div>
    </div>

    <?php if (!$isEdit): ?>
    <div>
      <label for="password" class="form-label">Collector login password <span class="text-red-500">*</span></label>
      <input type="password" id="password" name="password" class="form-input <?= isset($errors['password']) ? 'border-red-500' : '' ?>"
             required autocomplete="new-password">
      <p class="text-xs text-muted mt-1">The collector can sign in after their account is approved.</p>
      <?php if (!empty($errors['password'])): ?>
        <p class="text-red-600 text-xs mt-1"><?= e($errors['password'][0]) ?></p>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Zone + registration status -->
    <div class="grid grid-cols-2 gap-4">
      <div>
        <label for="zone_id" class="form-label">Zone</label>
        <select id="zone_id" name="zone_id" class="form-input">
          <option value="">- No zone -</option>
          <?php foreach ($zones as $z): ?>
            <option value="<?= (int)$z['id'] ?>" <?= ($old['zone_id']??'')===(string)$z['id']?'selected':'' ?>>
              <?= e($z['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <span class="form-label">Account status</span>
        <p class="text-sm text-muted py-3"><?= $isEdit ? e(ucfirst($collector['status'])) : 'Pending approval before sign-in' ?></p>
      </div>
    </div>

    <!-- Notes -->
    <div>
      <label for="notes" class="form-label">Notes</label>
      <textarea id="notes" name="notes" rows="3" class="form-input"><?= e($old['notes'] ?? '') ?></textarea>
    </div>

    <div class="flex gap-3 justify-end">
      <a href="<?= $isEdit ? '/collectors/'.e($collector['id']) : '/collectors' ?>" class="btn-secondary">Cancel</a>
      <button type="submit" class="btn-primary"><?= $isEdit ? 'Save Changes' : 'Add Collector' ?></button>
    </div>
  </form>
</div>
