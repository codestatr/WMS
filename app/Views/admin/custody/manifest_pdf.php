<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?= t('common.auto.waste_transfer_manifest') ?><?= e($manifestRef) ?></title>
  <style>
    @page { margin: 34px 36px; }
    body { font-family: DejaVu Sans, sans-serif; color: <?= e(theme_color('text')) ?>; font-size: 10px; }
    h1 { margin: 0 0 5px; font-size: 21px; }
    .meta { color: <?= e(theme_color('text-muted')) ?>; line-height: 1.7; }
    table { width: 100%; border-collapse: collapse; margin-top: 20px; }
    th { background: <?= e(theme_color('sidebar-bg')) ?>; color: <?= e(theme_color('sidebar-text')) ?>; text-align: left; padding: 7px 5px; font-size: 9px; }
    td { border-bottom: 1px solid <?= e(theme_color('surface-border')) ?>; padding: 7px 5px; vertical-align: top; }
    .center { text-align: center; }
    .declaration { margin-top: 22px; padding: 12px; border: 1px solid <?= e(theme_color('surface-border')) ?>; line-height: 1.6; }
    .signatures { margin-top: 32px; width: 100%; }
    .signatures td { width: 50%; border: 0; padding: 0 24px 0 0; }
    .line { margin-top: 36px; border-top: 1px solid <?= e(theme_color('input-border')) ?>; padding-top: 5px; }
  </style>
</head>
<body>
  <h1><?= t('common.auto.waste_transfer_manifest') ?></h1>
  <div class="meta">
    Organisation: <strong><?= e($orgName) ?></strong><br>
    Manifest reference: <strong><?= e($manifestRef) ?></strong><br>
    Generated: <?= e(date('d M Y H:i')) ?> &nbsp; | &nbsp; Transfer steps: <?= count($chain) ?>
  </div>

  <table>
    <thead><tr>
      <th class="center">Step</th><th><?= t('common.auto.waste_category') ?></th><th>Weight</th><th>From</th>
      <th>To</th><th><?= t('common.auto.transfer_location') ?></th><th>Date</th><th>Status</th><th>Notes</th>
    </tr></thead>
    <tbody>
      <?php foreach ($chain as $i => $rec): ?>
        <tr>
          <td class="center"><?= $i + 1 ?> / <?= count($chain) ?></td>
          <td><?= e($rec['category_name'] ?? '—') ?></td>
          <td><?= number_format((float) ($rec['weight_kg'] ?? 0), 2) ?> <?= e($rec['unit'] ?? 'kg') ?></td>
          <td><?= e($rec['from_name'] ?? '—') ?></td>
          <td><?= e($rec['to_name'] ?? '—') ?></td>
          <td><?= e($rec['transfer_location'] ?? '—') ?></td>
          <td><?= e(substr((string) ($rec['transferred_at'] ?? ''), 0, 16)) ?></td>
          <td><?= e(ucwords(str_replace('_', ' ', (string) ($rec['status'] ?? '')))) ?></td>
          <td><?= e($rec['transfer_notes'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="declaration">
    <strong><?= t('common.auto.transfer_declaration') ?></strong><br>
    This manifest records the waste transfer steps shown above. The parties responsible for each handoff should verify the details and applicable local requirements.
  </div>
  <table class="signatures"><tr>
    <td><div class="line">Transferred by / signature</div></td>
    <td><div class="line">Received by / signature</div></td>
  </tr></table>
</body>
</html>
