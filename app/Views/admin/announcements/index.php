<?php /* Admin: Announcements list */ ?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"> <?= te('announcements.heading') ?></h2>
    <?php if ($gate?->allows('announcements.manage')): ?>
      <a href="/announcements/create" class="btn-primary">+ <?= te('announcements.new') ?></a>
    <?php endif; ?>
  </div>

  <!-- Filter tabs -->
  <div class="flex gap-2 text-sm flex-wrap">
    <?php foreach (['' => te('announcements.all'), 'published' => te('announcements.published'), 'unpublished' => te('announcements.drafts')] as $val => $label): ?>
      <a href="/announcements<?= $val ? '?status='.$val : '' ?>"
         class="px-3 py-1 rounded-sm border <?= $filter === $val ? 'bg-brand-800 text-white border-brand-800' : 'border-surface hover:bg-surface-tint' ?>">
        <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="card p-0 overflow-hidden">
    <?php if (empty($rows)): ?>
      <div class="p-10 text-center text-muted">
        <?= ui_icon('bell', 'ui-icon text-4xl') ?>
        <p class="mt-2"> <?= te('announcements.empty') ?></p>
        <?php if ($gate?->allows('announcements.manage')): ?>
          <a href="/announcements/create" class="btn-primary mt-4 inline-block"> <?= te('announcements.create_first') ?></a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <ul class="divide-y divide-surface">
        <?php foreach ($rows as $ann): ?>
          <li class="px-4 py-4 flex items-start justify-between gap-4">
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2 flex-wrap mb-1">
                <?php if (!empty($ann['is_pinned'])): ?>
                  <span class="badge badge-warning text-xs"> <?= te('announcements.pinned') ?></span>
                <?php endif; ?>
                <?php if (!empty($ann['published_at'])): ?>
                  <span class="badge badge-success text-xs"><?= te('announcements.published') ?></span>
                <?php else: ?>
                  <span class="badge badge-neutral text-xs"> <?= te('announcements.draft') ?></span>
                <?php endif; ?>
                <?php if (!empty($ann['type']) && $ann['type'] !== 'general'): ?>
                  <span class="text-xs text-muted uppercase"><?= e($ann['type']) ?></span>
                <?php endif; ?>
              </div>
              <p class="font-medium text-sm text-gray-800 truncate"><?= e($ann['title']) ?></p>
              <p class="text-xs text-muted mt-0.5 line-clamp-1"><?= e(mb_strimwidth(strip_tags($ann['body']), 0, 100, '…')) ?></p>
              <p class="text-xs text-muted mt-1">By <?= e($ann['author_name'] ?? 'System') ?> · <?= e(substr($ann['created_at'],0,10)) ?></p>
            </div>
            <div class="flex gap-2 flex-shrink-0 items-center">
              <?php if ($gate?->allows('announcements.manage')): ?>
                <a href="/announcements/<?= (int)$ann['id'] ?>/edit" class="text-xs text-link hover:underline">Edit</a>
                <form method="POST" action="/announcements/<?= (int)$ann['id'] ?>/pin" class="inline">
                  <?= csrf_field() ?>
                  <button class="text-xs <?= !empty($ann['is_pinned']) ? 'text-yellow-700 hover:underline' : 'text-amber-600 hover:underline' ?>"><?= !empty($ann['is_pinned']) ? te('announcements.unpin') : te('announcements.pin') ?></button>
                </form>
                <?php if (!empty($ann['published_at'])): ?>
                  <form method="POST" action="/announcements/<?= (int)$ann['id'] ?>/unpublish" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-orange-600 hover:underline"> <?= te('announcements.unpublish') ?></button>
                  </form>
                <?php else: ?>
                  <form method="POST" action="/announcements/<?= (int)$ann['id'] ?>/publish" class="inline">
                    <?= csrf_field() ?>
                    <button class="text-xs text-green-700 hover:underline"> <?= te('announcements.publish') ?></button>
                  </form>
                <?php endif; ?>
                <form method="POST" action="/announcements/<?= (int)$ann['id'] ?>/delete" class="inline">
                  <?= csrf_field() ?>
                  <button class="text-xs text-red-600 hover:underline"
                          data-confirm="<?= e(te('announcements.confirm_delete')) ?>"><?= te('action.delete') ?></button>
                </form>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>

      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span><?= te('common.page') ?> <?= $page ?> <?= te('common.of') ?> <?= $last_page ?></span>
          <div class="flex gap-1">
            <?php for ($p = max(1,$page-2); $p <= min($last_page,$page+2); $p++): ?>
              <a href="?page=<?= $p ?><?= $filter ? '&status='.$filter : '' ?>"
                 class="px-3 py-1 rounded border <?= $p===$page?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
