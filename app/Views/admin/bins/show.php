<?php /* Bin detail */ ?>
<div class="max-w-xl space-y-6">
  <div class="flex items-start justify-between gap-4 flex-wrap">
    <div>
      <nav class="text-sm text-muted mb-1"><a href="/bins" class="hover:text-primary">Bins</a> / <span><?= e($bin['code']) ?></span></nav>
      <h2 class="text-xl font-bold text-brand-800 font-mono"><?= e($bin['code']) ?></h2>
    </div>
    <div class="flex gap-2">
      <a href="/bins/<?= (int)$bin['id'] ?>/label" target="_blank" class="btn-secondary text-sm"><?= ui_icon('printer') ?> Print QR Label</a>
      <?php if ($gate?->allows('bins.manage')): ?>
        <a href="/bins/<?= (int)$bin['id'] ?>/edit" class="btn-secondary text-sm"><?= te('action.edit') ?></a>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <dl class="grid grid-cols-2 gap-x-8 gap-y-3 text-sm">
      <?php foreach ([
        ['Type',ucwords(str_replace('_',' ',$bin['type']??''))],
        ['Size',$bin['size_litres'] ? $bin['size_litres'].'L' : '-'],
        ['Material',$bin['material']??'-'],
        ['Colour',$bin['color']??'-'],
        ['Condition',ucwords(str_replace('_',' ',$bin['condition']??''))],
        ['Status',ucwords(str_replace('_',' ',$bin['status']??''))],
        ['Deployed',substr($bin['deployed_at']??'-',0,10)],
        ['Location',$bin['location_label']??'-'],
        ['Plus Code',$bin['plus_code']??'-'],
      ] as [$lbl,$val]):?>
        <div><dt class="text-muted"><?= e($lbl) ?></dt><dd class="font-medium"><?= e((string)$val) ?></dd></div>
      <?php endforeach; ?>
    </dl>
  </div>

  <!-- Fill level update -->
  <div class="card space-y-3">
    <h3 class="font-semibold">Fill Level</h3>
    <?php $pct = (int)($bin['fill_level_pct'] ?? 0); ?>
    <div>
      <div class="flex justify-between text-sm mb-1">
        <span>Current: <strong><?= $pct ?>%</strong></span>
        <span class="text-muted"><?= e(substr($bin['fill_level_at']??'-',0,16)) ?></span>
      </div>
      <div class="w-full bg-gray-200 rounded-full h-3" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100">
        <div class="h-3 rounded-full <?= $pct >= 80 ? 'bg-red-500' : 'bg-brand-600' ?>"
             style="width:<?= $pct ?>%"></div>
      </div>
    </div>
    <?php if ($gate?->allows('bins.manage')): ?>
      <form method="POST" action="/bins/<?= (int)$bin['id'] ?>/fill" class="flex gap-3 items-end">
        <?= csrf_field() ?>
        <div class="flex-1">
          <label for="fill_pct" class="form-label text-xs">Update Fill Level (%)</label>
          <input type="range" id="fill_pct" name="fill_pct" min="0" max="100" step="5"
                 value="<?= $pct ?>" class="w-full accent-brand-800">
          <output id="fill_pct_out" for="fill_pct" class="text-sm font-mono text-brand-800"><?= $pct ?>%</output>
        </div>
        <button type="submit" class="btn-primary text-sm"><?= te('action.save') ?></button>
      </form>
    <?php endif; ?>
  </div>
</div>
<script>
  const slider = document.getElementById('fill_pct');
  const output = document.getElementById('fill_pct_out');
  slider?.addEventListener('input', () => { output.textContent = slider.value + '%'; });
</script>
