/**
 * WMS Service Worker
 *
 * Strategy:
 *  - App shell (CSS, JS, fonts, icons) — Cache First (long TTL)
 *  - Driver/Collector PWA pages       — Network First with offline fallback
 *  - Task action endpoints            — Network only; if offline, Background Sync queues them
 *  - All other pages                  — Network First
 *
 * Background Sync:
 *  - Tag 'wms-task-sync' triggers syncNow() in pwa-offline.js on reconnect
 *
 * Cache versioning:
 *  Bump CACHE_VERSION on deploy to invalidate old caches.
 */

const CACHE_VERSION   = 'wms-v1';
const SHELL_CACHE     = `${CACHE_VERSION}-shell`;
const PAGES_CACHE     = `${CACHE_VERSION}-pages`;
const APP_BASE_PATH   = new URL(self.registration.scope).pathname.replace(/\/$/, '');
const appPath         = path => `${APP_BASE_PATH}${path}`;

const SHELL_ASSETS = [
  '/css/app.min.css',
  '/js/app.js',
  '/js/pwa-offline.js',
  '/manifest.json',
  '/offline.html',
].map(appPath);

const PWA_ROUTES = [
  '/driver/jobs',
  '/driver/tasks/',
  '/driver/summary',
  '/collector/jobs',
];

const NEVER_CACHE = [
  '/driver/tasks/',     // action endpoints — complete/skip/problem/sync
  '/driver/sync',
  '/api/',
];

// ── Install ───────────────────────────────────────────────────────────────────

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(SHELL_CACHE).then(cache => {
      // Cache shell assets; fail silently for missing ones
      return Promise.allSettled(
        SHELL_ASSETS.map(url =>
          cache.add(url).catch(e => console.warn('[SW] Shell asset not cached:', url, e.message))
        )
      );
    }).then(() => self.skipWaiting())
  );
});

// ── Activate ──────────────────────────────────────────────────────────────────

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then(keys =>
      Promise.all(
        keys.filter(k => k !== SHELL_CACHE && k !== PAGES_CACHE)
            .map(k => caches.delete(k))
      )
    ).then(() => self.clients.claim())
  );
});

// ── Fetch ─────────────────────────────────────────────────────────────────────

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  const appRelativePath = url.pathname.startsWith(`${APP_BASE_PATH}/`)
    ? url.pathname.slice(APP_BASE_PATH.length)
    : url.pathname;

  // Only intercept same-origin GET/POST
  if (url.origin !== self.location.origin) return;

  // Never cache — task action endpoints
  if (NEVER_CACHE.some(p => appRelativePath.startsWith(p)) && request.method !== 'GET') {
    return; // fall through to network
  }

  // Shell assets — Cache First
  if (SHELL_ASSETS.some(a => url.pathname === a) || appRelativePath.startsWith('/fonts/')) {
    event.respondWith(cacheFirst(request, SHELL_CACHE));
    return;
  }

  // PWA pages — Network First with offline fallback
  if (request.method === 'GET' && PWA_ROUTES.some(r => appRelativePath.startsWith(r))) {
    event.respondWith(networkFirstWithFallback(request));
    return;
  }

  // Everything else — Network First (no offline fallback for admin pages)
  if (request.method === 'GET') {
    event.respondWith(networkFirst(request));
  }
});

// ── Background Sync ───────────────────────────────────────────────────────────

self.addEventListener('sync', (event) => {
  if (event.tag === 'wms-task-sync') {
    event.waitUntil(notifyClientsToSync());
  }
});

async function notifyClientsToSync() {
  const clients = await self.clients.matchAll({ type: 'window' });
  for (const client of clients) {
    client.postMessage({ type: 'SYNC_NOW' });
  }
}

// ── Push notifications (stub for Phase 13) ────────────────────────────────────

self.addEventListener('push', (event) => {
  if (!event.data) return;
  const data = event.data.json().catch(() => ({ title: 'WMS', body: event.data.text() }));
  event.waitUntil(
    data.then(d => self.registration.showNotification(d.title || 'WMS', {
      body:    d.body || '',
      data:    d,
      vibrate: [100, 50, 100],
    }))
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = event.notification.data?.url || appPath('/driver/jobs');
  event.waitUntil(
    self.clients.matchAll({ type: 'window' }).then(clients => {
      for (const client of clients) {
        if (client.url === targetUrl && 'focus' in client) return client.focus();
      }
      return self.clients.openWindow(targetUrl);
    })
  );
});

// ── Cache strategies ──────────────────────────────────────────────────────────

async function cacheFirst(request, cacheName) {
  const cached = await caches.match(request);
  if (cached) return cached;
  try {
    const resp = await fetch(request);
    if (resp.ok) {
      const c = await caches.open(cacheName);
      c.put(request, resp.clone());
    }
    return resp;
  } catch {
    return new Response('Offline', { status: 503 });
  }
}

async function networkFirst(request) {
  try {
    return await fetch(request);
  } catch {
    const cached = await caches.match(request);
    return cached || new Response('Offline', { status: 503 });
  }
}

async function networkFirstWithFallback(request) {
  const cache = await caches.open(PAGES_CACHE);
  try {
    const resp = await fetch(request);
    if (resp.ok) cache.put(request, resp.clone());
    return resp;
  } catch {
    const cached = await cache.match(request);
    if (cached) return cached;
    const offline = await caches.match(appPath('/offline.html'));
    return offline || new Response(
      '<!DOCTYPE html><html><body style="font-family:sans-serif;padding:2rem;text-align:center">' +
      '<h1>You are offline</h1><p>Your actions are saved and will sync when you reconnect.</p>' +
      `<a href="${appPath('/driver/jobs')}">Try again</a></body></html>`,
      { headers: { 'Content-Type': 'text/html' } }
    );
  }
}
