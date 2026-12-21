// AEROHR Minimal Safe Service Worker (Checkpoint 7H.11)
// STRICT PRIVACY RULE: NEVER caches private photos, payroll data, documents, authenticated pages, or attendance evidence.
// NEVER queues offline attendance submissions as official attendance.
const STATIC_CACHE = 'aerohr-static-v1';
const SAFE_STATIC_ASSETS = ['/manifest.webmanifest'];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(STATIC_CACHE).then((cache) => cache.addAll(SAFE_STATIC_ASSETS)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== STATIC_CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  if (event.request.method !== 'GET' || !SAFE_STATIC_ASSETS.includes(url.pathname)) {
    return; // Network-only for all authenticated, private, and attendance traffic
  }
  event.respondWith(caches.match(event.request).then((cached) => cached || fetch(event.request)));
});
