/**
 * Saint Porphyrius Service Worker
 * Enables offline functionality and PWA features
 */

const CACHE_NAME = 'sp-app-v3';
const OFFLINE_URL = '/app/';

// Assets to cache on install
const STATIC_ASSETS = [
  '/app/',
  '/wp-content/plugins/Saint-Porphyrius/assets/css/main.css',
  '/wp-content/plugins/Saint-Porphyrius/assets/css/unified.css',
  '/wp-content/plugins/Saint-Porphyrius/assets/js/main.js',
  '/wp-content/plugins/Saint-Porphyrius/assets/icons/icon-192x192.png',
  '/wp-content/plugins/Saint-Porphyrius/assets/icons/icon-512x512.png',
  'https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700&display=swap'
];

// Install event - cache static assets
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => {
        console.log('SP Service Worker: Caching static assets');
        return cache.addAll(STATIC_ASSETS.filter(url => !url.startsWith('http')));
      })
      .then(() => self.skipWaiting())
  );
});

// Activate event - clean up old caches
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((cacheNames) => {
        return Promise.all(
          cacheNames
            .filter((cacheName) => cacheName !== CACHE_NAME)
            .map((cacheName) => caches.delete(cacheName))
        );
      })
      .then(() => self.clients.claim())
  );
});

// Fetch event - network first, fallback to cache
self.addEventListener('fetch', (event) => {
  // Skip cross-origin requests
  if (!event.request.url.startsWith(self.location.origin)) {
    return;
  }

  // Skip all non-GET requests (POST/PUT/DELETE – AJAX, forms, etc.)
  if (event.request.method !== 'GET') {
    return;
  }

  // Skip admin-ajax.php, wp-admin, and wp-json
  if (event.request.url.includes('admin-ajax.php') || 
      event.request.url.includes('wp-json') ||
      event.request.url.includes('wp-admin')) {
    return;
  }

  // Handle navigation requests (HTML pages) – network first, offline fallback
  if (event.request.mode === 'navigate') {
    event.respondWith(
      fetch(event.request)
        .catch(async () => {
          const cached = await caches.match(OFFLINE_URL);
          // Return cached offline page or a minimal fallback — never return undefined
          return cached || new Response(
            '<html dir="rtl"><body style="font-family:sans-serif;text-align:center;padding:40px"><h2>لا يوجد اتصال بالإنترنت</h2><p>تحقق من اتصالك وحاول مرة أخرى.</p></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
          );
        })
    );
    return;
  }

  // Handle static asset requests – network first, cache fallback
  event.respondWith(
    fetch(event.request)
      .then((response) => {
        // Cache successful GET responses for static assets
        if (response.ok) {
          const responseToCache = response.clone();
          caches.open(CACHE_NAME)
            .then((cache) => {
              cache.put(event.request, responseToCache);
            });
        }
        return response;
      })
      .catch(async () => {
        const cached = await caches.match(event.request);
        // Return cached response or a transparent 503 — never return undefined
        return cached || new Response('', { status: 503, statusText: 'Service Unavailable' });
      })
  );
});

// ---------------------------------------------------------------------------
// Push notifications (native Web Push, sent by the site itself)
// ---------------------------------------------------------------------------

const DEFAULT_ICON = '/wp-content/plugins/Saint-Porphyrius/assets/icons/icon-192x192.png';
const DEFAULT_BADGE = '/wp-content/plugins/Saint-Porphyrius/assets/icons/icon-72x72.png';

self.addEventListener('push', (event) => {
  let data = {};

  if (event.data) {
    try {
      data = event.data.json();
    } catch (e) {
      data = { body: event.data.text() };
    }
  }

  const options = {
    body: data.body || 'ابن/بنت برفوريوس! لديك إشعار جديد ⛪',
    icon: data.icon || DEFAULT_ICON,
    badge: data.badge || DEFAULT_BADGE,
    vibrate: [100, 50, 100],
    dir: 'rtl',
    lang: 'ar',
    data: {
      url: data.url || '/app/'
    }
  };

  // Same tag = the newer message replaces the older one instead of stacking.
  if (data.tag) {
    options.tag = data.tag;
    options.renotify = true;
  }

  // A push must always end in a visible notification, or the browser may
  // revoke the subscription.
  event.waitUntil(
    self.registration.showNotification(data.title || 'القديس برفوريوس', options)
  );
});

// Open the target page: reuse an app window that is already open if there is one.
self.addEventListener('notificationclick', (event) => {
  event.notification.close();

  const target = new URL((event.notification.data && event.notification.data.url) || '/app/', self.location.origin);
  // Never navigate off-site from a notification.
  const url = target.origin === self.location.origin ? target.href : self.location.origin + '/app/';

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      for (const client of windowClients) {
        if (client.url.indexOf(self.location.origin + '/app') === 0 && 'focus' in client) {
          return client.focus().then((focused) => {
            if (focused && 'navigate' in focused) {
              return focused.navigate(url).catch(() => self.clients.openWindow(url));
            }
            return self.clients.openWindow(url);
          });
        }
      }
      return self.clients.openWindow(url);
    })
  );
});

// The browser replaced the subscription (keys rotated or it expired). Subscribe
// again with the same key; the page stores the new endpoint on the next visit.
self.addEventListener('pushsubscriptionchange', (event) => {
  const oldOptions = event.oldSubscription && event.oldSubscription.options;
  if (!oldOptions || !oldOptions.applicationServerKey) {
    return;
  }

  event.waitUntil(
    self.registration.pushManager.subscribe({
      userVisibleOnly: true,
      applicationServerKey: oldOptions.applicationServerKey
    }).catch(() => {})
  );
});
