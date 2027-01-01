/* Budgeting RinoNet Service Worker (Static Assets Only) */
const CACHE_NAME = 'rinonet-budgeting-static-v1';
const STATIC_PREFIXES = ['/build/', '/favicon/', '/images/', '/js/'];

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))
            )
        ).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    // Never cache non-GET requests or sensitive dynamic/JSON endpoints
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    const isStaticAsset = STATIC_PREFIXES.some((prefix) => url.pathname.startsWith(prefix));
    if (!isStaticAsset) return;

    event.respondWith(
        caches.match(req).then((cached) => {
            if (cached) return cached;
            return fetch(req).then((res) => {
                if (res && res.status === 200 && res.type === 'basic') {
                    const copy = res.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(req, copy));
                }
                return res;
            });
        })
    );
});
