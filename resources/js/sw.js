importScripts('/offline-store.js');

const CACHE_VERSION = 'fms-wellpoint-__BUILD_VERSION__';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const RUNTIME_CACHE = `${CACHE_VERSION}-runtime`;
const PRECACHE = [
    '/offline.html',
    '/offline-store.js',
    '/fonts/anuphan/anuphan.css',
    '/fonts/anuphan/thai.woff2',
    '/fonts/anuphan/latin.woff2',
    '/manifest.webmanifest',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
];

const buildAssetPath = entry => {
    if (! entry
        || typeof entry.file !== 'string'
        || entry.file.includes('..')
        || ! /^assets\/(?:[\w.-]+\/)*[\w.-]+\.js$/.test(entry.file)
        || ! /^[a-f0-9]{12}$/.test(entry.version)) {
        throw new Error('Missing offline build');
    }

    return `/build/${entry.file}?v=${entry.version}`;
};

async function installShell() {
    const cache = await caches.open(STATIC_CACHE);
    const manifest = await fetch('/build/manifest.json', { cache: 'reload', redirect: 'error' });
    if (! manifest.ok) throw new Error('Build manifest unavailable');
    const entries = await manifest.clone().json();
    const assets = new Set(PRECACHE);

    function include(key) {
        const entry = entries[key];
        const asset = buildAssetPath(entry);

        if (assets.has(asset)) return;
        assets.add(asset);
        for (const dependency of entry.imports || []) include(dependency);
    }

    include('resources/js/offline.js');
    await cache.addAll([...assets].map(asset => new Request(asset, { cache: 'reload', redirect: 'error' })));
    await cache.put('/build/manifest.json', manifest);
}

self.addEventListener('install', event => event.waitUntil(installShell()));

self.addEventListener('activate', (event) => {
    event.waitUntil(Promise.all([
        caches.keys().then((keys) => Promise.all(
            keys.filter((key) => key.startsWith('fms-wellpoint-') && ! [STATIC_CACHE, RUNTIME_CACHE].includes(key))
                .map((key) => caches.delete(key)),
        )),
        self.clients.claim(),
    ]));
});

self.addEventListener('message', (event) => {
    if (event.data?.type === 'SKIP_WAITING') self.skipWaiting();
    if (event.data?.type === 'PREPARE_OCR') {
        event.waitUntil(caches.open(RUNTIME_CACHE).then(cache => cache.addAll([
            '/vendor/tesseract/worker.min.js',
            '/vendor/tesseract/core/tesseract-core-lstm.wasm.js',
            '/vendor/tesseract/lang/eng.traineddata.gz',
            '/vendor/tesseract/lang/tha.traineddata.gz',
        ])).then(() => event.ports[0]?.postMessage(true), () => event.ports[0]?.postMessage(false)));
    }
});

self.addEventListener('sync', event => {
    if (event.tag === self.WellPointOffline.tag) {
        event.waitUntil(self.WellPointOffline.sync().then(status => {
            if (status === 'offline') throw new Error('Offline');
        }));
    }
});

const isCacheableAsset = (url) => url.origin === self.location.origin && (
    url.pathname.startsWith('/build/')
    || url.pathname.startsWith('/fonts/anuphan/')
    || url.pathname.startsWith('/vendor/tesseract/')
    || url.pathname.startsWith('/icons/')
    || url.pathname === '/manifest.webmanifest'
    || url.pathname === '/offline-store.js'
);

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (url.origin === self.location.origin && request.method === 'POST' && url.pathname === '/logout') {
        event.waitUntil(self.WellPointOffline.clear());
    }
    if (request.method !== 'GET') return;

    if (request.mode === 'navigate') {
        if (url.origin === self.location.origin && url.pathname === '/offline.html') {
            event.respondWith(caches.match('/offline.html').then(cached => cached || fetch(request)));
        } else {
            event.respondWith(fetch(request).catch(() => caches.match('/offline.html')));
        }
        return;
    }

    if (! isCacheableAsset(url)) return;

    event.respondWith(caches.match(request).then(async (cached) => {
        if (cached) return cached;

        const response = await fetch(request);
        const cacheControl = response.headers.get('Cache-Control') || '';

        if (response.ok && ! response.redirected && ! /private|no-store/i.test(cacheControl)) {
            const cache = await caches.open(RUNTIME_CACHE);
            await cache.put(request, response.clone());
        }

        return response;
    }));
});

self.addEventListener('push', (event) => {
    const topic = event.data?.json()?.topic;
    const paths = { activities: '/activities', achievements: '/challenges', rewards: '/rewards' };
    event.waitUntil(self.registration.showNotification('FMS WellPoint', {
        data: { path: Object.hasOwn(paths, topic) ? paths[topic] : '/notifications' },
        body: 'มีความเคลื่อนไหวใหม่ เปิดแอปเพื่อดูรายละเอียด',
        icon: '/icons/icon-192.png',
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(self.clients.openWindow(event.notification.data?.path ?? '/notifications'));
});
