<?php
/** Field map of the authenticated user's own assigned stops. */
$mapPoints = array_map(static fn(array $task): array => [
    'id' => (int)$task['id'],
    'lat' => (float)$task['lat'],
    'lng' => (float)$task['lng'],
    'label' => (string)($task['customer_name'] ?? $task['location_label'] ?? ('Stop #' . $task['id'])),
], $mapTasks ?? []);
?>
<div class="space-y-4">
  <div class="flex items-center justify-between gap-3">
    <div>
      <h2 class="font-bold text-lg">Collection stops</h2>
      <p class="text-sm text-muted"><?= e(date('D d M Y', strtotime($date))) ?></p>
    </div>
    <a href="<?= e($isCollector ?? false ? '/collector/jobs' : '/driver/jobs') ?>" class="btn-secondary text-sm">Back to jobs</a>
  </div>

  <form method="GET" action="<?= e($mapPath ?? '/driver/map') ?>" class="card flex items-end gap-3">
    <div class="flex-1">
      <label for="map-date" class="form-label text-xs">Date</label>
      <input id="map-date" type="date" name="date" value="<?= e($date) ?>" class="form-input" required>
    </div>
    <button type="submit" class="btn-secondary">Show</button>
  </form>

  <?php if (!$mapPoints): ?>
    <div class="card text-center text-muted">
      No assigned stops with map coordinates were found for this date.
    </div>
  <?php else: ?>
    <div id="collection-map" class="h-80 rounded border border-surface bg-surface"
         role="img" aria-label="Map of your assigned collection stops"></div>
    <ol class="card space-y-2">
      <?php foreach ($mapPoints as $index => $point): ?>
        <li>
          <a class="text-link hover:underline" href="/driver/tasks/<?= $point['id'] ?>">
            <?= $index + 1 ?>. <?= e($point['label']) ?>
          </a>
        </li>
      <?php endforeach; ?>
    </ol>
    <script>
      (() => {
        const points = <?= json_encode($mapPoints, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const mapElement = document.getElementById('collection-map');
        if (!mapElement || !points.length) return;

        const showMap = () => {
          const map = L.map(mapElement);
          L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19
          }).addTo(map);
          const bounds = [];
          points.forEach((point, index) => {
            const location = [point.lat, point.lng];
            bounds.push(location);
            const marker = L.marker(location, {
              icon: L.divIcon({
                className: 'wms-map-marker',
                html: `<span>${index + 1}</span>`,
                iconSize: [30, 30],
                iconAnchor: [15, 15]
              })
            }).addTo(map);
            const link = document.createElement('a');
            link.href = `${window.WMS.baseUrl}/driver/tasks/${point.id}`;
            link.textContent = point.label;
            marker.bindPopup(link);
          });
          if (bounds.length === 1) map.setView(bounds[0], 15);
          else map.fitBounds(bounds, {padding: [24, 24], maxZoom: 16});
        };

        if (window.L) {
          showMap();
          return;
        }

        const css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
        document.head.appendChild(css);
        const script = document.createElement('script');
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        script.onload = showMap;
        script.onerror = () => {
          mapElement.textContent = 'The map could not load. Use the stop links below to open each task.';
          mapElement.classList.add('p-4', 'text-muted');
        };
        document.head.appendChild(script);
      })();
    </script>
    <style>
      .wms-map-marker { background: transparent; border: 0; }
      .wms-map-marker span { display: flex; width: 30px; height: 30px; align-items: center; justify-content: center; border-radius: 50%; background: var(--brand-800); color: white; font-weight: 700; border: 2px solid white; box-shadow: 0 1px 4px #0006; }
    </style>
  <?php endif; ?>
</div>
