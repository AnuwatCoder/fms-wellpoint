const CACHE_VERSION = 'fms-wellpoint-v2';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const RUNTIME_CACHE = `${CACHE_VERSION}-runtime`;
const PRECACHE = [
    '/offline.html',
    '/manifest.webmanifest',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.addAll(PRECACHE)));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(Promise.all([
        caches.keys().then((keys) => Promise.all(
            keys.filter((key) => key.startsWith('fms-wellpoint-') && ![STATIC_CACHE, RUNTIME_CACHE].includes(key))
                .map((key) => caches.delete(key)),
        )),
        self.clients.claim(),
    ]));
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'SKIP_WAITING') self.skipWaiting();
});

const isCacheableAsset = (url) => url.origin === self.location.origin && (
    url.pathname.startsWith('/build/')
    || url.pathname.startsWith('/vendor/tesseract/')
    || url.pathname.startsWith('/icons/')
    || url.pathname === '/manifest.webmanifest'
);

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET') return;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        return;
    }

    if (!isCacheableAsset(url)) return;

    event.respondWith(caches.match(request).then(async (cached) => {
        if (cached) return cached;

        const response = await fetch(request);
        const cacheControl = response.headers.get('Cache-Control') || '';

        if (response.ok && !/private|no-store/i.test(cacheControl)) {
            const cache = await caches.open(RUNTIME_CACHE);
            await cache.put(request, response.clone());
        }

        return response;
    }));
});
