<div class="space-y-4">
  <div class="flex items-center justify-between gap-3 flex-wrap">
    <div>
      <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.staff_accounts') ?></h2>
      <p class="text-sm text-muted mt-1">Manage access for finance, HR, reception, and operations staff.</p>
    </div>
    <?php if ($gate?->allows('users.manage')): ?>
      <a href="/staff/create" class="btn-primary">+ Add Staff Account</a>
    <?php endif; ?>
  </div>

  <div class="card p-0 overflow-x-auto">
    <?php if (!$staff): ?>
      <p class="p-8 text-center text-muted">No staff accounts found.</p>
    <?php else: ?>
      <table class="table-brand">
        <thead><tr><th>Name</th><th>Role</th><th>Email</th><th>Phone</th><th>Status</th><?php if ($gate?->allows('users.manage')): ?><th><?= t('common.auto.account_actions') ?></th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($staff as $person): ?>
          <tr>
            <td class="font-medium"><?= e($person['name']) ?></td>
            <td><?= e($person['role_name']) ?></td>
            <td><?= e($person['email'] ?? '—') ?></td>
            <td><?= e($person['phone'] ?? '—') ?></td>
            <td><span class="badge <?= ($person['status'] ?? '') === 'active' ? 'badge-success' : 'badge-neutral' ?>"><?= e(match ($person['status'] ?? '') { 'suspended' => 'Disabled', 'closed' => 'Blocked', default => ucfirst($person['status'] ?? 'Unknown') }) ?></span></td>
            <?php if ($gate?->allows('users.manage')): ?>
              <td><div class="flex flex-wrap gap-2">
                <?php if (($person['status'] ?? '') === 'pending'): ?>
                  <form method="POST" action="/staff/<?= (int)$person['id'] ?>/verification-code" onsubmit="return confirm('Generate a fresh six-digit verification code for this staff member?');"><?= csrf_field() ?><button class="btn-secondary" type="submit">Generate verification code</button></form>
                <?php endif; ?>
                <?php if ((int)$person['id'] !== (int)($user['id'] ?? 0)): ?>
                  <form method="POST" action="/staff/<?= (int)$person['id'] ?>/password-reset" onsubmit="return confirm('Generate a temporary password for this staff member? Their active sessions will end and they will need to choose a new password at next sign-in.');"><?= csrf_field() ?><button class="btn-secondary" type="submit"><?= t('common.auto.reset_password') ?></button></form>
                <?php endif; ?>
                <?php if (($person['status'] ?? '') === 'active'): ?>
                  <form method="POST" action="/staff/<?= (int)$person['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="action" value="disable"><button class="btn-secondary" type="submit">Disable</button></form>
                  <form method="POST" action="/staff/<?= (int)$person['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="action" value="block"><button class="btn-secondary" type="submit">Block</button></form>
                <?php elseif (in_array($person['status'] ?? '', ['suspended', 'closed'], true)): ?>
                  <form method="POST" action="/staff/<?= (int)$person['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="action" value="enable"><button class="btn-secondary" type="submit">Enable</button></form>
                  <?php if (($person['status'] ?? '') !== 'closed'): ?><form method="POST" action="/staff/<?= (int)$person['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="action" value="block"><button class="btn-secondary" type="submit">Block</button></form><?php endif; ?>
                <?php endif; ?>
                <form method="POST" action="/staff/<?= (int)$person['id'] ?>/delete" onsubmit="return confirm('Delete this staff account? This removes it from the active staff list and revokes access.');"><?= csrf_field() ?><button class="btn-secondary text-red-700" type="submit">Delete</button></form>
              </div></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
