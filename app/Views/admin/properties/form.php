<?php
$isEdit  = $property !== null;
$old     = $old ?? ($property ?? []);
$errors  = $errors ?? [];
?>
<div class="max-w-3xl space-y-6">
  <div class="flex items-center gap-3">
    <a href="<?= $isEdit ? '/properties/'.(int)$property['id'] : '/properties' ?>" class="text-muted hover:text-base">←</a>
    <h2 class="text-xl font-bold text-brand-800"><?= e($title) ?></h2>
  </div>

  <?php if (!empty(array_filter($errors))): ?>
    <div class="panel-tint border-red-400 bg-red-50 text-red-800 text-sm space-y-1" role="alert">
      <?php foreach ($errors as $msgs): foreach ($msgs as $m): ?>
        <p>• <?= e($m) ?></p>
      <?php endforeach; endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="POST"
        action="<?= $isEdit ? '/properties/'.(int)$property['id'] : '/properties' ?>"
        novalidate>
    <?= csrf_field() ?>
    <?php if ($isEdit): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>

    <!-- Basic info -->
    <div class="card space-y-4">
      <h3 class="font-semibold border-b border-surface pb-2"><?= te('common.basic_info') ?: 'Property Details' ?></h3>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <?php foreach ([
          ['plot_number',   'text', 'Plot / LR Number'],
          ['building_name', 'text', 'Building / House Name'],
          ['floor_unit',    'text', 'Floor / Unit'],
          ['total_units',   'number','Total Units'],
        ] as [$f, $t, $l]): ?>
          <div>
            <label for="f_<?= $f ?>" class="form-label"><?= e($l) ?></label>
            <input type="<?= $t ?>" id="f_<?= $f ?>" name="<?= $f ?>"
                   value="<?= e($old[$f] ?? '') ?>" min="1"
                   class="form-input <?= !empty($errors[$f]) ? 'border-red-500' : '' ?>">
            <?php if (!empty($errors[$f])): ?><p class="form-error"><?= e($errors[$f][0]) ?></p><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <div>
        <label for="f_landmark" class="form-label"><?= te('common.landmark') ?: 'Landmark / Access Notes' ?></label>
        <textarea id="f_landmark" name="landmark" rows="2"
                  class="form-input"><?= e($old['landmark'] ?? '') ?></textarea>
      </div>
      <div>
        <label for="f_gate_notes" class="form-label"><?= te('common.gate_notes') ?: 'Gate / Access Notes' ?></label>
        <input type="text" id="f_gate_notes" name="gate_notes" value="<?= e($old['gate_notes'] ?? '') ?>" class="form-input">
      </div>
    </div>

    <!-- Location -->
    <div class="card space-y-4 mt-4">
      <h3 class="font-semibold border-b border-surface pb-2"><?= te('common.location') ?: 'Location' ?></h3>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <label for="area_county" class="form-label">County</label>
          <select id="area_county" class="form-input"><option value=""><?= t('common.auto.select_county') ?></option></select>
        </div>
        <div>
          <label for="area_constituency" class="form-label"><?= t('common.auto.constituency') ?></label>
          <select id="area_constituency" class="form-input" disabled><option value=""><?= t('common.auto.select_constituency') ?></option></select>
        </div>
        <div>
          <label for="area_ward" class="form-label">Ward</label>
          <select id="area_ward" name="admin_area_id" class="form-input" disabled><option value=""><?= t('common.auto.select_ward') ?></option></select>
        </div>
      </div>
      <p class="text-xs text-muted">Choose the ward for this property. Map coordinates and Plus Code can still be added below.</p>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <label for="f_lat" class="form-label">Latitude</label>
          <input type="number" id="f_lat" name="lat" value="<?= e($old['lat'] ?? '') ?>"
                 step="0.0000001" class="form-input" id="lat-input">
        </div>
        <div>
          <label for="f_lng" class="form-label"><?= t('common.auto.longitude') ?></label>
          <input type="number" id="f_lng" name="lng" value="<?= e($old['lng'] ?? '') ?>"
                 step="0.0000001" class="form-input">
        </div>
        <div>
          <label for="f_plus_code" class="form-label">
            <?= te('common.plus_code') ?: 'Plus Code' ?>
            <a href="https://plus.codes" target="_blank" rel="noopener"
               class="text-link text-xs ms-1">(?)</a>
          </label>
          <input type="text" id="f_plus_code" name="plus_code"
                 value="<?= e($old['plus_code'] ?? '') ?>"
                 class="form-input font-mono uppercase"
                 placeholder="6GCRJG27+39"
                 <?= !empty($errors['plus_code']) ? 'aria-invalid="true"' : '' ?>>
          <?php if (!empty($errors['plus_code'])): ?>
            <p class="form-error"><?= e($errors['plus_code'][0]) ?></p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Leaflet map picker (lazy-loaded in low-data mode) -->
      <div class="map-load-trigger text-center cursor-pointer rounded border border-dashed border-surface py-6 text-muted text-sm"
           data-reveals="property-map" id="map-trigger">
        <?= ui_icon('map') ?> <?= te('common.click_to_load_map') ?: 'Click to load map picker' ?>
      </div>
      <div id="property-map" class="hidden h-72 rounded overflow-hidden border border-surface map-container"
           data-lat="<?= e($old['lat'] ?? '-1.2921') ?>"
           data-lng="<?= e($old['lng'] ?? '36.8219') ?>">
      </div>
    </div>

    <!-- Billing -->
    <div class="card space-y-4 mt-4">
      <h3 class="font-semibold border-b border-surface pb-2"><?= te('common.billing_mode') ?: 'Billing Mode' ?></h3>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label for="f_billing_mode" class="form-label"><?= te('common.billing_mode') ?: 'Billing Mode' ?> *</label>
          <select id="f_billing_mode" name="billing_mode"
                  class="form-input <?= !empty($errors['billing_mode']) ? 'border-red-500' : '' ?>" required>
            <?php foreach (['landlord','per_unit','fee_split','bulk_account'] as $m): ?>
              <option value="<?= e($m) ?>" <?= ($old['billing_mode'] ?? 'landlord') === $m ? 'selected' : '' ?>>
                <?= e(ucwords(str_replace('_', ' ', $m))) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="f_customer_id" class="form-label"><?= te('common.owner') ?: 'Owner / Landlord' ?></label>
          <input type="number" id="f_customer_id" name="customer_id"
                 value="<?= e($old['customer_id'] ?? '') ?>" class="form-input"
                 placeholder="Customer ID">
        </div>
      </div>
      <div>
        <label for="f_caretaker_name" class="form-label"><?= te('common.caretaker') ?: 'Caretaker Name' ?></label>
        <input type="text" id="f_caretaker_name" name="caretaker_name"
               value="<?= e($old['caretaker_name'] ?? '') ?>" class="form-input">
      </div>
      <div>
        <label for="f_caretaker_phone" class="form-label"><?= te('common.caretaker_phone') ?: 'Caretaker Phone' ?></label>
        <input type="tel" id="f_caretaker_phone" name="caretaker_phone"
               value="<?= e($old['caretaker_phone'] ?? '') ?>" class="form-input">
      </div>
    </div>

    <div class="flex gap-3 mt-4">
      <button type="submit" class="btn-primary"><?= te('action.save') ?></button>
      <a href="<?= $isEdit ? '/properties/'.(int)$property['id'] : '/properties' ?>"
         class="btn-secondary"><?= te('action.cancel') ?></a>
    </div>
  </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const areas = <?= json_encode($areaTree ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const selected = <?= json_encode($selectedAreaPath ?? ['county'=>0,'constituency'=>0,'ward'=>0]) ?>;
  const county = document.getElementById('area_county');
  const constituency = document.getElementById('area_constituency');
  const ward = document.getElementById('area_ward');
  if (!county || !constituency || !ward) return;

  const fill = (select, rows, placeholder, selectedId) => {
    select.replaceChildren(new Option(placeholder, ''));
    rows.forEach(row => select.add(new Option(row.name, row.id)));
    select.disabled = rows.length === 0;
    if (selectedId) select.value = String(selectedId);
  };
  const children = (level, parentId) => areas.filter(a => Number(a.level) === level && Number(a.parent_id || 0) === Number(parentId));
  fill(county, areas.filter(a => Number(a.level) === 1), 'Select county', selected.county);
  fill(constituency, children(2, selected.county), 'Select constituency', selected.constituency);
  fill(ward, children(3, selected.constituency), 'Select ward', selected.ward);
  county.addEventListener('change', () => {
    fill(constituency, children(2, county.value), 'Select constituency', 0);
    fill(ward, [], 'Select ward', 0);
  });
  constituency.addEventListener('change', () => fill(ward, children(3, constituency.value), 'Select ward', 0));
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const mapDiv = document.getElementById('property-map');
  if (!mapDiv) return;

  document.getElementById('map-trigger')?.addEventListener('click', function() {
    this.remove();
    mapDiv.classList.remove('hidden');
    loadPropertyMap(mapDiv);
  });

  function loadPropertyMap(div) {
    if (!window.L) {
      const link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
      document.head.appendChild(link);
      const script = document.createElement('script');
      script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
      script.onload = () => initMap(div);
      document.head.appendChild(script);
    } else {
      initMap(div);
    }
  }

  function initMap(div) {
    const lat = parseFloat(div.dataset.lat) || -1.2921;
    const lng = parseFloat(div.dataset.lng) || 36.8219;
    const map = L.map(div).setView([lat, lng], 16);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '© OpenStreetMap contributors'
    }).addTo(map);

    const markerIcon = L.divIcon({
      html: <?= json_encode(ui_icon('pin', 'ui-icon text-red-600')) ?>,
      iconSize: [24, 24], iconAnchor: [12, 24], className: ''
    });

    const marker = L.marker([lat, lng], { draggable: true, icon: markerIcon }).addTo(map);

    function updateFields(latlng) {
      document.getElementById('f_lat').value = latlng.lat.toFixed(7);
      document.getElementById('f_lng').value = latlng.lng.toFixed(7);
      // Generate Plus Code via server-side fallback (JS PlusCode not included to keep bundle small)
      fetch(`${window.WMS.baseUrl}/api/v1/plus-code?lat=${latlng.lat}&lng=${latlng.lng}`, {
        headers: {'X-Csrf-Token': window.WMS?.csrfToken || ''}
      })
      .then(r => r.ok ? r.json() : null)
      .then(d => { if (d?.code) document.getElementById('f_plus_code').value = d.code; })
      .catch(() => {});
    }

    marker.on('dragend', e => updateFields(e.target.getLatLng()));
    map.on('click', e => { marker.setLatLng(e.latlng); updateFields(e.latlng); });
  }
});
</script>
