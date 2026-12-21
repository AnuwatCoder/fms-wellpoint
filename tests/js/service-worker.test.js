import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8');
const origin = 'https://app.example';

function worker(fetch, offline = {}) {
    const handlers = {};
    const saved = [];
    const cache = {
        put: async request => saved.push(request.url || request),
        addAll: async requests => saved.push(...requests.map(request => request.url || request)),
    };
    const caches = {
        open: async () => cache,
        match: async key => key === '/offline.html' ? new Response('offline') : undefined,
    };
    const self = {
        addEventListener: (name, handler) => { handlers[name] = handler; },
        location: { origin },
    };
    class LocalRequest extends Request {
        constructor(path, options) { super(new URL(path, origin), options); }
    }
    runInNewContext(source, {
        self, caches, fetch, URL, Request: LocalRequest,
        importScripts(path) {
            assert.equal(path, '/offline-store.js');
            self.WellPointOffline = offline;
        },
    });
    return {
        saved,
        dispatch(name, data = {}) {
            let pending;
            handlers[name]({ ...data, waitUntil: promise => { pending = promise; } });
            return pending;
        },
        request(path, mode = 'cors', method = 'GET') {
            let result;
            const request = { url: new URL(path, origin).href, mode, method };
            handlers.fetch({ request, respondWith: promise => { result = promise; } });
            return result;
        },
    };
}

test('navigation uses the network and falls back to the static offline page', async () => {
    let online = true;
    const sw = worker(async () => {
        if (!online) throw new Error('offline');
        return new Response('member page');
    });
    assert.equal(await (await sw.request('/dashboard', 'navigate')).text(), 'member page');
    online = false;
    assert.equal(await (await sw.request('/dashboard', 'navigate')).text(), 'offline');
    assert.deepEqual(sw.saved, []);
});

test('private paths, third-party assets and writes bypass the service worker cache', () => {
    const sw = worker(() => assert.fail('unexpected fetch'));
    for (const path of ['/pwa/snapshot', '/pwa/evidence', '/steps/evidence/1/file', '/settings/profile', '/livewire/update', 'https://third.example/build/app.js']) {
        assert.equal(sw.request(path), undefined);
    }
    assert.equal(sw.request('/build/app.js', 'cors', 'POST'), undefined);
});

test('installation caches the offline entry and its shared code without member responses', async () => {
    const sw = worker(async path => {
        assert.equal(path, '/build/manifest.json');
        return Response.json({
            'resources/js/offline.js': { file: 'assets/offline.js', imports: ['assets/chunks/ocr.js'], version: '111111111111' },
            'assets/chunks/ocr.js': { file: 'assets/chunks/ocr.js', imports: [], version: '222222222222' },
            'resources/js/app.js': { file: 'assets/app.js', imports: [], version: '333333333333' },
        });
    });
    await sw.dispatch('install');
    for (const path of ['/offline.html', '/offline-store.js', '/build/assets/offline.js?v=111111111111', '/build/assets/chunks/ocr.js?v=222222222222']) {
        assert.ok(sw.saved.includes(origin + path));
    }
    assert.ok(!sw.saved.some(path => path.includes('/build/assets/app.js')));
    assert.ok(!sw.saved.some(path => path.includes('/pwa/')));
});

test('installation rejects manifest paths that can escape the build directory', async () => {
    const sw = worker(async () => Response.json({
        'resources/js/offline.js': { file: 'assets/../private.js', imports: [], version: '111111111111' },
    }));

    await assert.rejects(sw.dispatch('install'), /Missing offline build/);
});

test('only evidence sync events trigger uploads and only local logout clears the offline database', async () => {
    const events = [];
    const sw = worker(() => assert.fail('unexpected fetch'), {
        tag: 'wellpoint-evidence',
        sync: async () => { events.push('sync'); },
        clear: async () => { events.push('clear'); },
    });
    await sw.dispatch('sync', { tag: 'other' });
    await sw.dispatch('fetch', { request: { method: 'POST', url: 'https://other.example/logout' } });
    assert.deepEqual(events, []);
    await sw.dispatch('sync', { tag: 'wellpoint-evidence' });
    await sw.dispatch('fetch', { request: { method: 'POST', url: origin + '/logout' } });
    assert.deepEqual(events, ['sync', 'clear']);
    assert.deepEqual(sw.saved, []);
});

test('only successful public assets without redirects are cached', async () => {
    let response;
    const sw = worker(async () => response);
    for (response of [
        new Response('', { headers: { 'Cache-Control': 'private' } }),
        new Response('', { headers: { 'Cache-Control': 'no-store' } }),
        new Response('', { status: 404 }),
        { ok: true, redirected: true, headers: new Headers() },
    ]) {
        await sw.request('/build/app.js');
    }
    assert.deepEqual(sw.saved, []);
    response = new Response('asset');
    await sw.request('/build/app.js');
    assert.deepEqual(sw.saved, [origin + '/build/app.js']);
});
