/* HEXAGON app service worker: offline shell and phone notifications. */
const VERSION = 'hx-1.9.12';
const SHELL = [
  './',
  'offline.html',
  'css/app.css?v=1.9.12',
  'css/pages.css?v=1.9.12',
  'css/customer.css?v=1.9.12',
  'css/employee.css?v=1.9.12',
  'css/admin.css?v=1.9.12',
  'js/icons.js?v=1.9.12',
  'js/core.js?v=1.9.12',
  'js/auth.js?v=1.9.12',
  'js/customer.js?v=1.9.12',
  'js/employee.js?v=1.9.12',
  'js/admin.js?v=1.9.12',
  'js/admin-people.js?v=1.9.12',
  'js/admin-areas.js?v=1.9.12',
  'js/admin-money.js?v=1.9.12',
  'js/admin-setup.js?v=1.9.12',
  'js/qr.js?v=1.9.12',
  'images/logo-mark.svg',
  'images/logo-wordmark.svg',
  'images/icon-192.png',
  'images/notification-icon.png',
  'images/notification-badge.png',
  'images/favicon.svg'
];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(VERSION).then((c) => c.addAll(SHELL)).catch(() => null).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') { return; }
  const url = new URL(req.url);
  // Live data, uploads, private files, the installer and other sites always go to the network.
  // /file/* is per-user authorized content — caching it in CacheStorage leaks it across
  // sessions and serves stale images after DB resets reuse file ids.
  if (url.origin !== self.location.origin || url.pathname.includes('/upload') || url.pathname.startsWith('/file/') || url.pathname.endsWith('.php')) { return; }

  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).then((res) => {
        // Never cache signed-in pages or redirects; only the public shell is worth keeping offline.
        if (res.ok && !res.redirected && url.pathname === '/') {
          const copy = res.clone();
          caches.open(VERSION).then((c) => c.put(req, copy)).catch(() => null);
        }
        return res;
      }).catch(() => caches.match(req, { ignoreSearch: true }).then((hit) => hit || caches.match('offline.html')))
    );
    return;
  }

  // Styles, scripts and images: serve fast from cache, refresh in the background.
  event.respondWith(
    caches.match(req).then((hit) => {
      const net = fetch(req).then((res) => {
        if (res.ok) {
          const copy = res.clone();
          caches.open(VERSION).then((c) => c.put(req, copy)).catch(() => null);
        }
        return res;
      }).catch(() => hit);
      return hit || net;
    })
  );
});

/* Pushes carry no payload. Ask the app what's new, then show it. */
self.addEventListener('push', (event) => {
  event.waitUntil(
    fetch('notifications/count', { credentials: 'include', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then((r) => r.json())
      .then((res) => res && res.ok && res.data ? res.data : null)
      .catch(() => null)
      .then((d) => {
        const n = d && d.latest;
        const home = (d && d.home) || './';
        const title = (n && n.title) || 'HEXAGON';
        return self.registration.showNotification(title, {
          body: (n && n.body) || 'You have a new update. Open the app to see it.',
          icon: 'images/notification-icon.png',
          badge: 'images/notification-badge.png',
          tag: n && n.id ? 'hx-' + n.id : 'hx-update',
          data: { url: n && n.link ? home + '#' + n.link : home }
        });
      })
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const target = new URL(event.notification.data && event.notification.data.url ? event.notification.data.url : './', self.registration.scope).href;
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      for (const c of list) {
        if (c.url.split('#')[0] === target.split('#')[0] && 'focus' in c) {
          c.navigate(target).catch(() => null);
          return c.focus();
        }
      }
      return self.clients.openWindow(target);
    })
  );
});
