<?php /* Translation string editor */ ?>
<div class="space-y-4" x-data="{ saving: null }">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3">
      <a href="/translations" class="text-muted hover:text-base">← Translations</a>
      <h2 class="text-xl font-bold text-brand-800"><?= e($domain) ?> / <?= e($locale) ?></h2>
    </div>
    <?php if ($gate?->allows('translations.approve')): ?>
      <form method="POST" action="/translations/bulk-approve">
        <?= csrf_field() ?>
        <input type="hidden" name="locale" value="<?= e($locale) ?>">
        <input type="hidden" name="domain" value="<?= e($domain) ?>">
        <button class="btn-primary text-sm"
                data-confirm="Bulk-approve all machine drafts for <?= e($domain) ?>/<?= e($locale) ?>?">
          <?= ui_icon('check') ?> Bulk Approve Drafts
        </button>
      </form>
    <?php endif; ?>
  </div>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <input type="hidden" name="locale" value="<?= e($locale) ?>">
    <div>
      <label class="form-label text-xs">Domain</label>
      <select name="domain" class="form-input text-sm" onchange="this.form.submit()">
        <?php foreach ($domains as $d): ?>
          <option value="<?= e($d) ?>" <?= $domain===$d?'selected':'' ?>><?= e($d) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label text-xs">Status</label>
      <select name="status" class="form-input text-sm">
        <option value="">All</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= $status===$s?'selected':'' ?>><?= e(ucfirst(str_replace('_',' ',$s))) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="flex-1 min-w-40">
      <label class="form-label text-xs">Search</label>
      <input type="search" name="search" value="<?= e($search) ?>" class="form-input text-sm" placeholder="key or source text…">
    </div>
    <button type="submit" class="btn-primary text-sm">Filter</button>
  </form>

  <!-- String table -->
  <div class="card p-0 overflow-hidden">
    <div class="px-4 py-3 border-b border-surface text-sm text-muted flex justify-between">
      <span><?= number_format($result['total']) ?> strings</span>
      <span>Page <?= $result['page'] ?> / <?= $result['last_page'] ?></span>
    </div>

    <?php if (empty($result['data'])): ?>
      <div class="p-8 text-center text-muted">No strings found.</div>
    <?php else: ?>
      <div class="divide-y divide-surface">
        <?php foreach ($result['data'] as $row): ?>
          <?php
          $st = $row['status'] ?? 'missing';
          $badgeColor = match ($st) {
              'approved'     => 'badge-success',
              'machine_draft'=> 'badge-info',
              'needs_review' => 'badge-warning',
              'outdated'     => 'badge-danger',
              default        => 'badge-neutral',
          };
          ?>
          <div class="px-4 py-3 grid grid-cols-1 md:grid-cols-5 gap-3 items-start" id="str-<?= (int)$row['id'] ?>">
            <!-- Key + source -->
            <div class="md:col-span-2">
              <p class="font-mono text-xs text-brand-800"><?= e($row['key']) ?></p>
              <p class="text-xs text-muted mt-0.5 italic"><?= e(mb_strimwidth($row['source_text']??'',0,120,'…')) ?></p>
              <?php if ($row['context_note']): ?>
                <p class="text-xs text-orange-600 mt-0.5"><?= ui_icon('info') ?> <?= e($row['context_note']) ?></p>
              <?php endif; ?>
            </div>

            <!-- Translation textarea -->
            <div class="md:col-span-2">
              <?php if ($gate?->allows('translations.edit')): ?>
                <form method="POST" action="/translations/save"
                      class="flex gap-2 items-start">
                  <?= csrf_field() ?>
                  <input type="hidden" name="string_id" value="<?= (int)$row['id'] ?>">
                  <input type="hidden" name="locale"    value="<?= e($locale) ?>">
                  <input type="hidden" name="domain"    value="<?= e($domain) ?>">
                  <textarea name="value" rows="2"
                            class="form-input text-sm flex-1 font-<?= in_array($locale,['ar','he','fa'],true)?'[noto-arabic]':'mono' ?>"><?= e($row['translated'] ?? '') ?></textarea>
                  <div class="flex flex-col gap-1">
                    <select name="status" class="form-input text-xs py-1">
                      <?php foreach (['machine_draft','needs_review','approved'] as $s): ?>
                        <option value="<?= e($s) ?>" <?= ($row['status']??'')===$s?'selected':'' ?>><?= e(ucfirst(str_replace('_',' ',$s))) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn-primary text-xs py-1 px-2">Save</button>
                  </div>
                </form>
              <?php else: ?>
                <p class="text-sm"><?= e($row['translated'] ?? '<em class="text-muted">-</em>') ?></p>
              <?php endif; ?>
            </div>

            <!-- Status badge -->
            <div class="flex items-center">
              <span class="badge <?= $badgeColor ?> text-xs">
                <?= e(ucfirst(str_replace('_',' ', $st))) ?>
              </span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Pagination -->
      <?php if ($result['last_page'] > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex gap-1 justify-center flex-wrap">
          <?php
          $base = "?locale={$locale}&domain={$domain}&status={$status}&search=" . urlencode($search);
          for ($p=max(1,$result['page']-3); $p<=min($result['last_page'],$result['page']+3); $p++):
          ?>
            <a href="<?= $base ?>&page=<?= $p ?>"
               class="px-3 py-1 rounded border text-sm <?= $p===$result['page']?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>">
              <?= $p ?>
            </a>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
