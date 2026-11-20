<?php
$statusColors = [
    'pending'   => 'badge-warning',
    'sent'      => 'badge-info',
    'delivered' => 'badge-success',
    'failed'    => 'badge-danger',
    'opted_out' => 'badge-neutral',
];
$statusIcons = [
    'pending'   => 'clock',
    'sent'      => 'file',
    'delivered' => 'check',
    'failed'    => 'close',
    'opted_out' => 'close',
];
?>
<div class="space-y-4">
  <div class="flex items-center justify-between flex-wrap gap-4">
    <h2 class="text-xl font-bold text-brand-800"><?= t('common.auto.sms_outbox') ?></h2>
    <div class="flex gap-2">
      <a href="/sms/inbox"    class="btn-secondary text-sm"><?= ui_icon('message') ?> Inbox</a>
      <a href="/sms/opt-outs" class="btn-secondary text-sm"><?= ui_icon('close') ?> Opt-Outs (<?= (int)$optOutCount ?>)</a>
    </div>
  </div>

  <!-- Monthly cost summary -->
  <div class="grid grid-cols-3 gap-3">
    <?php
    $summaryItems = [
      ['This Month (SMS)',     number_format((int)($monthlyCost['total_sms']      ?? 0))],
      ['Segments',             number_format((int)($monthlyCost['total_segments'] ?? 0))],
      ['Est. Cost',            format_money((int)($monthlyCost['total_minor'] ?? 0), $currency)],
    ];
    foreach ($summaryItems as [$lbl, $val]):
    ?>
      <div class="card text-center">
        <p class="text-lg font-bold text-brand-800"><?= e($val) ?></p>
        <p class="text-xs text-muted"><?= e($lbl) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Filters -->
  <form method="GET" class="card flex flex-wrap gap-3 items-end">
    <div>
      <label for="status" class="form-label">Status</label>
      <select id="status" name="status" class="form-input">
        <option value=""><?= te('general.all') ?></option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= ($filters['status']??'')===$s?'selected':'' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="from" class="form-label">From</label>
      <input type="date" id="from" name="from" value="<?= e($filters['from']??'') ?>" class="form-input">
    </div>
    <div>
      <label for="to" class="form-label">To</label>
      <input type="date" id="to" name="to" value="<?= e($filters['to']??'') ?>" class="form-input">
    </div>
    <button type="submit" class="btn-primary"><?= te('action.filter') ?></button>
    <?php if (array_filter($filters)): ?><a href="/sms" class="btn-secondary"><?= te('action.cancel') ?></a><?php endif; ?>
  </form>

  <!-- Table -->
  <div class="card p-0 overflow-x-auto">
    <?php if (empty($rows)): ?>
      <div class="p-8 text-center text-muted"><?= ui_icon('phone', 'ui-icon text-4xl') ?><p class="mt-2"><?= te('general.no_results') ?></p></div>
    <?php else: ?>
      <table class="table-brand">
        <thead>
          <tr>
            <th>MSISDN</th>
            <th>Body (preview)</th>
            <th>Encoding</th>
            <th>Segments</th>
            <th>Provider</th>
            <th>Sent</th>
            <th>Status</th>
            <th><span class="sr-only">Reports</span></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $sms): ?>
            <tr>
              <td class="font-mono text-sm"><?= e($sms['msisdn']) ?></td>
              <td class="text-sm max-w-xs">
                <span class="truncate block" title="<?= e($sms['body']) ?>">
                  <?= e(mb_strimwidth($sms['body'] ?? '', 0, 60, '…')) ?>
                </span>
              </td>
              <td class="text-xs">
                <span class="badge badge-neutral"><?= e(strtoupper($sms['encoding'] ?? 'gsm7')) ?></span>
              </td>
              <td class="text-center text-sm"><?= (int)($sms['segment_count'] ?? 1) ?></td>
              <td class="text-xs text-muted"><?= e($sms['provider'] ?? '-') ?></td>
              <td class="text-xs text-muted"><?= e(substr($sms['sent_at'] ?? $sms['created_at'] ?? '', 0, 16)) ?></td>
              <td>
                <span class="badge <?= $statusColors[$sms['status']] ?? 'badge-neutral' ?>">
                  <?= ui_icon($statusIcons[$sms['status']] ?? 'circle') ?>
                  <?= e(ucfirst($sms['status'])) ?>
                </span>
              </td>
              <td class="text-end">
                <button type="button"
                        class="text-xs text-link hover:underline"
                        onclick="loadReports(<?= (int)$sms['id'] ?>, this)">
                  DLR
                </button>
              </td>
            </tr>
            <tr id="dlr-row-<?= (int)$sms['id'] ?>" class="hidden">
              <td colspan="8" class="px-4 py-2 bg-surface-tint text-xs font-mono"></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <!-- Pagination -->
      <?php if ($last_page > 1): ?>
        <div class="px-4 py-3 border-t border-surface flex items-center justify-between text-sm text-muted flex-wrap gap-2">
          <span><?= te('pagination.showing', [':from'=>($page-1)*$per_page+1,':to'=>min($page*$per_page,$total),':total'=>$total]) ?></span>
          <div class="flex gap-1">
            <?php for($p=max(1,$page-2);$p<=min($last_page,$page+2);$p++): ?>
              <a href="?page=<?= $p ?>&status=<?= urlencode($filters['status']??'') ?>"
                 class="px-3 py-1 rounded border <?= $p===$page?'bg-brand-800 text-white border-brand-800':'border-surface hover:bg-surface-tint' ?>"><?= $p ?></a>
            <?php endfor; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<script>
function loadReports(id, btn) {
  const row = document.getElementById('dlr-row-' + id);
  const td  = row?.querySelector('td');
  if (!row) return;
  if (!row.classList.contains('hidden')) { row.classList.add('hidden'); return; }
  row.classList.remove('hidden');
  td.textContent = 'Loading…';
  fetch(window.WMS.baseUrl + '/sms/' + id + '/delivery-reports', {
    headers: { 'Accept': 'application/json', 'X-Csrf-Token': window.WMS?.csrfToken || '' }
  })
  .then(r => r.json())
  .then(reports => {
    if (!reports.length) { td.textContent = 'No delivery reports yet.'; return; }
    td.innerHTML = reports.map(r =>
      `<span class="me-4">${r.received_at?.slice(0,16)} - ${r.status}</span>`
    ).join('');
  })
  .catch(() => { td.textContent = 'Error loading reports.'; });
}
</script>
