/**
 * WMS PWA Offline Queue
 *
 * Uses IndexedDB to queue task actions (complete/skip/problem) when offline.
 * On reconnect, syncs the queue to POST /driver/sync.
 *
 * Architecture:
 *  - IndexedDB store: "offline_queue" — {id, type, taskId, data, timestamp, attempts}
 *  - Text fields and small proof photos are queued when navigator.onLine===false
 *  - Conflict handling: server returns per-action success; failed items get retried
 *    up to MAX_RETRIES then moved to "dead_letter" store for review
 *  - Background sync via SyncManager API where available; setInterval fallback
 *
 * Exported globals: window.WmsOffline.add(), .syncNow(), .queueSize()
 */
(function () {
  'use strict';

  const DB_NAME    = 'wms_pwa';
  const DB_VERSION = 1;
  const STORE      = 'offline_queue';
  const DEAD_STORE = 'dead_letter';
  const MAX_RETRY  = 3;
  const SYNC_TAG   = 'wms-task-sync';

  let db = null;

  // ── IndexedDB bootstrap ───────────────────────────────────────────────────

  function openDb() {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(DB_NAME, DB_VERSION);

      req.onupgradeneeded = (e) => {
        const d = e.target.result;
        if (!d.objectStoreNames.contains(STORE)) {
          const s = d.createObjectStore(STORE, { keyPath: 'id' });
          s.createIndex('timestamp', 'timestamp');
        }
        if (!d.objectStoreNames.contains(DEAD_STORE)) {
          d.createObjectStore(DEAD_STORE, { keyPath: 'id' });
        }
      };

      req.onsuccess = (e) => { db = e.target.result; resolve(db); };
      req.onerror   = (e) => reject(e.target.error);
    });
  }

  function tx(storeName, mode, fn) {
    return new Promise((resolve, reject) => {
      const t = db.transaction(storeName, mode);
      const s = t.objectStore(storeName);
      const r = fn(s);
      r.onsuccess = () => resolve(r.result);
      r.onerror   = () => reject(r.error);
    });
  }

  function getAll(storeName) {
    return new Promise((resolve, reject) => {
      const t  = db.transaction(storeName, 'readonly');
      const s  = t.objectStore(storeName);
      const r  = s.getAll();
      r.onsuccess = () => resolve(r.result);
      r.onerror   = () => reject(r.error);
    });
  }

  // ── Queue management ──────────────────────────────────────────────────────

  /**
   * Add an action to the offline queue.
   * @param {string} type       - 'complete' | 'skip' | 'problem'
   * @param {number} taskId
   * @param {Object} data       - form fields as key-value
   */
  async function enqueue(type, taskId, data) {
    if (!db) await openDb();
    const item = {
      id:        crypto.randomUUID(),
      type,
      task_id:   taskId,
      data,
      timestamp: Date.now(),
      attempts:  0,
    };
    await tx(STORE, 'readwrite', s => s.add(item));
    showOfflineToast(`Action queued offline. Will sync when online.`);
    updateBadge();
    return item.id;
  }

  async function dequeue(id) {
    if (!db) return;
    await tx(STORE, 'readwrite', s => s.delete(id));
  }

  async function moveToDead(item, error) {
    if (!db) return;
    await tx(DEAD_STORE, 'readwrite', s => s.put({ ...item, error, dead_at: Date.now() }));
    await dequeue(item.id);
  }

  async function queueSize() {
    if (!db) await openDb();
    return new Promise((resolve) => {
      const t = db.transaction(STORE, 'readonly');
      const r = t.objectStore(STORE).count();
      r.onsuccess = () => resolve(r.result);
      r.onerror   = () => resolve(0);
    });
  }

  // ── Sync ──────────────────────────────────────────────────────────────────

  async function syncNow() {
    if (!navigator.onLine) return;
    if (!db) await openDb();

    const items = await getAll(STORE);
    if (!items.length) return;

    // Sort by timestamp ascending (oldest first)
    items.sort((a, b) => a.timestamp - b.timestamp);

    const payload = items.map(item => ({
      id:      item.id,
      type:    item.type,
      task_id: item.task_id,
      data:    item.data,
    }));

    const batches = [];
    let batch = [];
    for (const action of payload) {
      const candidate = [...batch, action];
      if (batch.length && (candidate.length > 100 || JSON.stringify({ actions: candidate }).length > 2500000)) {
        batches.push(batch);
        batch = [action];
      } else {
        batch = candidate;
      }
    }
    if (batch.length) batches.push(batch);

    const results = [];
    try {
      const baseUrl = window.WMS?.baseUrl || new URL('.', document.baseURI).pathname.replace(/\/$/, '');
      for (const actions of batches) {
        const res = await fetch(`${baseUrl}/driver/sync`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Csrf-Token': window.WMS?.csrfToken || '',
          },
          body: JSON.stringify({ actions }),
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const json = await res.json();
        results.push(...(json.results || []));
      }
    } catch (err) {
      console.warn('[WmsOffline] Sync request failed:', err.message);
      return;
    }

    // Process results
    for (const result of results) {
      const item = items.find(i => i.id === result.id);
      if (!item) continue;

      if (result.success) {
        await dequeue(item.id);
        window.WmsToast?.('success', `Task #${item.task_id} synced.`);
      } else {
        item.attempts++;
        if (item.attempts >= MAX_RETRY) {
          await moveToDead(item, result.error || 'Unknown error');
          console.warn(`[WmsOffline] Task ${item.task_id} moved to dead letter after ${MAX_RETRY} attempts.`);
        } else {
          // Update attempt count
          await tx(STORE, 'readwrite', s => s.put(item));
        }
      }
    }

    updateBadge();

    // Reload job list if currently on it
    if (location.pathname === '/driver/jobs' || location.pathname === '/collector/jobs') {
      setTimeout(() => location.reload(), 800);
    }
  }

  // ── Form interception ─────────────────────────────────────────────────────

  /**
   * Intercept forms with [data-offline-type] when offline.
   * Collects form data, queues the action, shows feedback.
   */
  function installFormInterceptor() {
    document.addEventListener('submit', async (e) => {
      const form = e.target;
      const offlineType = form.dataset?.offlineType;
      if (!offlineType) return;       // not an offline-capable form
      if (navigator.onLine) return;   // online — let it submit normally

      e.preventDefault();

      const taskId = parseInt(form.dataset.taskId || '0', 10);
      if (!taskId) return;

      // Preserve form values and a small compressed-by-device image proof in IndexedDB.
      const data = {};
      const fd = new FormData(form);
      for (const [key, val] of fd.entries()) {
        if (typeof val === 'string') data[key] = val;
      }
      const photo = fd.get('photo');
      if (photo instanceof File && photo.size > 0) {
        if (!['image/jpeg','image/png','image/webp'].includes(photo.type) || photo.size > 1024 * 1024) {
          window.WmsToast?.('error', 'Offline proof photo must be JPEG, PNG, or WebP and no larger than 1 MB.');
          return;
        }
        data.offline_photo = await new Promise((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = () => resolve(String(reader.result || ''));
          reader.onerror = () => reject(reader.error || new Error('Could not read photo.'));
          reader.readAsDataURL(photo);
        });
      }

      // Validate mandatory skip reason
      if (offlineType === 'skip' && !data.reason) {
        window.WmsToast?.('error', 'Skip reason is required.');
        return;
      }

      await enqueue(offlineType, taskId, data);

      // Visually mark stop as actioned
      form.closest('details')?.setAttribute('open', '');
      const btn = form.querySelector('[type="submit"]');
      if (btn) { btn.disabled = true; btn.textContent = '✓ Queued (will sync)'; }
    });
  }

  // ── Connectivity listeners ────────────────────────────────────────────────

  window.addEventListener('online', () => {
    const banner = document.getElementById('offline-banner');
    if (banner) banner.classList.add('hidden');
    syncNow();
  });

  window.addEventListener('offline', () => {
    const banner = document.getElementById('offline-banner');
    if (banner) banner.classList.remove('hidden');
  });

  // Fallback polling (SyncManager registered in sw.js)
  setInterval(() => { if (navigator.onLine) syncNow(); }, 30_000);

  // ── Badge ─────────────────────────────────────────────────────────────────

  async function updateBadge() {
    const n = await queueSize();
    const el = document.getElementById('offline-queue-badge');
    if (!el) return;
    el.textContent = n > 0 ? `${n} pending` : '';
    el.classList.toggle('hidden', n === 0);
  }

  // ── Toast helper ─────────────────────────────────────────────────────────

  function showOfflineToast(msg) {
    window.WmsToast?.('warning', msg);
  }

  // ── Initialise ────────────────────────────────────────────────────────────

  openDb().then(() => {
    installFormInterceptor();
    updateBadge();
    if (navigator.onLine) syncNow();
  }).catch(err => {
    console.warn('[WmsOffline] IndexedDB unavailable:', err.message);
  });

  // ── Public API ────────────────────────────────────────────────────────────

  window.WmsOffline = { enqueue, syncNow, queueSize, dequeue };

})();
