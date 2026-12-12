import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8');
const origin = 'https://app.example';

function worker(fetch) {
    const handlers = {};
    const saved = [];
    const cache = { put: async request => saved.push(request.url) };
    const caches = {
        open: async () => cache,
        match: async key => key === '/offline.html' ? new Response('offline') : undefined,
    };
    const self = {
        addEventListener: (name, handler) => { handlers[name] = handler; },
        location: { origin },
    };
    runInNewContext(source, { self, caches, fetch, URL });
    return {
        saved,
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
    for (const path of ['/steps/evidence/1/file', '/settings/profile', '/livewire/update', 'https://third.example/build/app.js']) {
        assert.equal(sw.request(path), undefined);
    }
    assert.equal(sw.request('/build/app.js', 'cors', 'POST'), undefined);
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
