<?php /* Audit Log viewer */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"> <?= te('audit.heading') ?></h2>
    <a href="/audit-log?export=csv&<?= http_build_query(array_filter($filters)) ?>"
       class="btn-secondary text-sm">↓ CSV</a>
  </div>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label class="form-label"> <?= te('audit.user') ?></label>
      <select name="user_id" class="form-input">
        <option value=""> <?= te('audit.all_users') ?></option>
        <?php foreach ($users as $u): ?>
          <option value="<?= (int)$u['id'] ?>" <?= ($filters['user_id']??'')===(string)$u['id']?'selected':'' ?>>
            <?= e($u['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label"> <?= te('audit.action') ?></label>
      <select name="action" class="form-input">
        <option value=""> <?= te('audit.all_actions') ?></option>
        <?php foreach ($actions as $a): ?>
          <option value="<?= e($a['action']) ?>" <?= ($filters['action']??'')===$a['action']?'selected':'' ?>>
            <?= e($a['action']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label"> <?= te('audit.from') ?></label>
      <input type="date" name="from" value="<?= e($filters['from']??'') ?>" class="form-input">
    </div>
    <div>
      <label class="form-label"> <?= te('audit.to') ?></label>
      <input type="date" name="to" value="<?= e($filters['to']??'') ?>" class="form-input">
    </div>
    <button type="submit" class="btn-primary"> <?= te('audit.filter') ?></button>
    <?php if (array_filter($filters)): ?><a href="/audit-log" class="btn-secondary"> <?= te('audit.clear') ?></a><?php endif; ?>
  </form>

  <!-- Table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted">
        <?= ui_icon('clipboard', 'ui-icon text-4xl') ?>
        <p class="mt-2"> <?= te('audit.empty') ?></p>
      </div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr><th><?= te('audit.timestamp') ?></th><th><?= te('audit.user') ?></th><th><?= te('audit.action') ?></th><th>IP</th><th><?= te('audit.notes') ?></th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td class="font-mono text-xs text-muted"><?= e(substr($row['created_at'],0,19)) ?></td>
              <td class="text-sm"><?= e($row['user_name'] ?? te('audit.system')) ?></td>
              <td>
                <span class="badge badge-info text-xs font-mono"><?= e($row['action']) ?></span>
              </td>
              <td class="font-mono text-xs text-muted"><?= e($row['ip_address'] ?? '-') ?></td>
              <td class="text-xs text-muted max-w-xs">
                <?php
                $notes = $row['notes'] ?? '';
                // Pretty-print if JSON
                if (str_starts_with($notes,'{') || str_starts_with($notes,'[')) {
                    $decoded = json_decode($notes, true);
                    if ($decoded) {
                        $notes = implode(', ', array_map(
                            fn($k,$v) => $k.': '.json_encode($v),
                            array_keys($decoded), $decoded
                        ));
                    }
                }
                ?>
                <span class="truncate block" title="<?= e($row['notes']??'') ?>">
                  <?= e(mb_strimwidth($notes, 0, 80, '…')) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
        <span><?= number_format($total) ?> <?= te('audit.entries') ?></span>
        <?php if ($last_page > 1): ?>
          <div class="flex gap-1">
            <?php for ($p=max(1,$page-2);$p<=min($last_page,$page+2);$p++): ?>
              <a href="?page=<?= $p ?>&<?= http_build_query(array_filter($filters)) ?>"
                 class="px-3 py-1 rounded border <?= $p===$page?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>">
                <?= $p ?>
              </a>
            <?php endfor; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
