/**
 * ============================================================
 * VendoLink — Background Service Worker (sw.js)
 * ============================================================
 * Enables Progressive Web App (PWA) background push notifications,
 * native lockscreen alerts on Android/iOS/PC, and offline caching.
 */

const CACHE_NAME = 'vendolink-v2.6';
const basePath = new URL(self.registration.scope).pathname.replace(/\/$/, '');
const ASSETS_TO_CACHE = [
  `${basePath}/manifest.json`,
  `${basePath}/assets/css/app.css`,
  `${basePath}/assets/js/app.js`
];

// 1. Service Worker Install
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return cache.addAll(ASSETS_TO_CACHE).catch(() => {});
    })
  );
  self.skipWaiting();
});

// 2. Service Worker Activate
self.addEventListener('activate', (event) => {
  event.waitUntil(self.clients.claim());
});

// 3. Handle Background Push Events (Native lockscreen / background alert)
self.addEventListener('push', (event) => {
  let payload = {
    title: 'VendoLink System Alert',
    body: 'Hardware telemetry update received.',
    icon: 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"%3E%3Crect width="100" height="100" rx="22" fill="%230ea5e9"/%3E%3Cpath d="M56 12 27 54h20l-5 34 31-46H52z" fill="white"/%3E%3C/svg%3E',
    data: { url: `${basePath}/dashboard/alerts.php` }
  };

  if (event.data) {
    try {
      payload = Object.assign(payload, event.data.json());
    } catch (e) {
      payload.body = event.data.text();
    }
  }

  const options = {
    body: payload.body,
    icon: payload.icon,
    badge: payload.icon,
    vibrate: [200, 100, 200],
    data: payload.data || { url: `${basePath}/dashboard/alerts.php` },
    actions: [
      { action: 'open', title: 'Open Dashboard' },
      { action: 'close', title: 'Dismiss' }
    ]
  };

  event.waitUntil(
    self.registration.showNotification(payload.title, options)
  );
});

// 4. Handle Notification Click (Open Dashboard when tapped from lockscreen)
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = (event.notification.data && event.notification.data.url) ? event.notification.data.url : `${basePath}/dashboard/alerts.php`;

  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
      for (let client of clientList) {
        if (client.url.startsWith(self.registration.scope) && 'focus' in client) {
          return client.focus();
        }
      }
      if (clients.openWindow) {
        return clients.openWindow(targetUrl);
      }
    })
  );
});
