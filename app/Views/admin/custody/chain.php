<?php $statusColors=['in_transit'=>'badge-warning','received'=>'badge-info','disposed'=>'badge-success']; ?>
<div class="space-y-5">
  <div class="flex items-start justify-between flex-wrap gap-4">
    <div>
      <div class="flex items-center gap-3"><a href="/custody" class="text-muted hover:text-base">← Custody</a></div>
      <h2 class="text-xl font-bold text-brand-800 mt-1"><?= t('common.auto.manifest') ?><?= e($manifestRef) ?></h2>
      <p class="text-sm text-muted"><?= count($chain) ?> step<?= count($chain)!==1?'s':'' ?> in chain</p>
    </div>
    <div class="flex gap-2">
      <a href="/custody/manifest/<?= urlencode($manifestRef) ?>" class="btn-secondary text-sm">↓ Download Manifest</a>
      <?php if ($gate?->allows('custody.manage')): ?>
        <a href="/custody/create?manifest=<?= urlencode($manifestRef) ?>" class="btn-primary text-sm">+ Add Step</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Chain timeline -->
  <div class="space-y-0">
    <?php foreach ($chain as $i => $step): ?>
      <?php $isLast = $i === count($chain)-1; ?>
      <div class="flex gap-4">
        <!-- Timeline marker -->
        <div class="flex flex-col items-center">
          <div class="w-8 h-8 rounded-sm flex items-center justify-center text-white text-sm font-bold
                      <?= $step['status']==='disposed'?'bg-green-600':($step['status']==='received'?'bg-blue-600':'bg-yellow-500') ?>">
            <?= $i+1 ?>
          </div>
          <?php if (!$isLast): ?><div class="w-0.5 bg-gray-200 flex-1 my-1 min-h-8"></div><?php endif; ?>
        </div>

        <!-- Step card -->
        <div class="card mb-3 flex-1">
          <div class="flex items-start justify-between flex-wrap gap-3">
            <div>
              <div class="flex items-center gap-2 mb-1">
                <span class="badge <?= $statusColors[$step['status']]??'badge-neutral' ?> text-xs">
                  <?= e(ucfirst(str_replace('_',' ',$step['status']))) ?>
                </span>
                <span class="text-xs text-muted"><?= e(substr($step['transferred_at'],0,16)) ?></span>
              </div>
              <p class="font-semibold text-sm"><?= e($step['from_name']??'-') ?> → <?= e($step['to_name']??'-') ?></p>
              <p class="text-xs text-muted mt-0.5">
                <?= e($step['category_name']??'-') ?> ·
                <?= number_format((float)$step['weight_kg'],1) ?> <?= e($step['unit']??'kg') ?>
                <?php if ($step['transfer_location']): ?> · <?= e($step['transfer_location']) ?><?php endif; ?>
              </p>
              <?php if ($step['transfer_notes']): ?>
                <p class="text-xs text-muted mt-1 italic"><?= e($step['transfer_notes']) ?></p>
              <?php endif; ?>
            </div>

            <!-- Actions -->
            <div class="flex gap-2 flex-shrink-0">
              <?php if ($step['status']==='in_transit' && $gate?->allows('custody.manage')): ?>
                <form method="POST" action="/custody/<?= (int)$step['id'] ?>/confirm" class="flex gap-2">
                  <?= csrf_field() ?>
                  <input type="text" name="notes" class="form-input text-xs py-1" placeholder="Receipt notes">
                  <button class="btn-primary text-xs"><?= ui_icon('check') ?> Confirm</button>
                </form>
              <?php endif; ?>
              <?php if ($step['status']==='received' && $gate?->allows('custody.dispose')): ?>
                <form method="POST" action="/custody/<?= (int)$step['id'] ?>/dispose" class="flex gap-2">
                  <?= csrf_field() ?>
                  <input type="text" name="facility" class="form-input text-xs py-1 w-40" placeholder="Disposal facility" required>
                  <button class="btn-primary text-xs bg-green-700 hover:bg-green-800"><?= ui_icon('recycle') ?> Dispose</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
