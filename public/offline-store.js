// Shared by the active page and the service worker. Never persist the session token.
(() => {
    const lifetime = 7 * 86400000;
    const tag = 'wellpoint-evidence';
    const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel('wellpoint-offline') : null;
    let connection;
    let running;

    function database() {
        if (!connection) {
            connection = new Promise((resolve, reject) => {
                const open = indexedDB.open('wellpoint-offline', 1);
                open.onupgradeneeded = () => {
                    open.result.createObjectStore('device');
                    open.result.createObjectStore('uploads', { keyPath: 'id' });
                };
                open.onsuccess = () => {
                    open.result.onversionchange = () => {
                        open.result.close();
                        connection = null;
                    };
                    resolve(open.result);
                };
                open.onerror = () => reject(open.error);
            });
        }
        return connection;
    }

    // Check the activation inside the same transaction as every write. A late network
    // response must never repopulate a signed-out device or another member's queue.
    async function transaction(mode, action) {
        const db = await database();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(['device', 'uploads'], mode);
            const device = tx.objectStore('device');
            const uploads = tx.objectStore('uploads');
            const read = device.get('active');
            let result;
            tx.oncomplete = () => resolve(result);
            tx.onabort = () => reject(tx.error || new Error('ไม่สามารถบันทึกข้อมูลในเครื่องได้'));
            read.onsuccess = () => {
                try {
                    result = action(read.result, device, uploads);
                } catch (error) {
                    tx.abort();
                    reject(error);
                }
            };
        });
    }

    function announce(type, details = {}) {
        const data = { type, ...details };
        channel?.postMessage(data);
        if (typeof document !== 'undefined') {
            window.dispatchEvent(new CustomEvent('wellpoint-offline', { detail: data }));
        }
    }

    if (channel && typeof document !== 'undefined') {
        channel.onmessage = ({ data }) => window.dispatchEvent(new CustomEvent('wellpoint-offline', { detail: data }));
    }

    async function clear(activation) {
        const removed = await transaction('readwrite', (profile, device, uploads) => {
            if (!profile || (activation && profile.activation !== activation)) return false;
            device.clear();
            uploads.clear();
            return true;
        });
        if (removed) announce('cleared');
    }

    async function current() {
        const profile = await transaction('readonly', active => active);
        if (profile && Date.now() >= profile.expires) {
            await clear(profile.activation);
            return null;
        }
        return profile || null;
    }

    async function list(profile) {
        if (!profile || profile.locked) return [];
        const read = await transaction('readonly', (active, device, uploads) =>
            active?.activation === profile.activation && !active.locked ? uploads.getAll() : null);
        return (read?.result || []).filter(row => row.owner === profile.owner);
    }

    async function change(profile, action) {
        return transaction('readwrite', (active, device, uploads) => {
            if (!active || active.activation !== profile.activation || active.owner !== profile.owner || active.expires <= Date.now()) {
                throw new Error('ข้อมูลบัญชีเปลี่ยนไป กรุณาเปิดโหมดออฟไลน์ใหม่');
            }
            return action(active, device, uploads);
        });
    }

    async function registerSync() {
        try {
            const registration = await navigator.serviceWorker?.getRegistration();
            await registration?.sync?.register(tag);
        } catch {
            // Foreground retries are also available in browsers without Background Sync.
        }
    }

    async function enqueue(profile, photo, fields) {
        if (!photo?.size || !profile?.snapshot?.providers) throw new Error('กรุณาเลือกภาพหลักฐาน');
        const id = crypto.randomUUID();
        await change(profile, (active, device, uploads) => {
            if (active.locked || !active.snapshot.providers) throw new Error('กรุณาเข้าสู่ระบบอีกครั้ง');
            uploads.add({ id, owner: active.owner, created: Date.now(), photo, fields, error: null });
        });
        announce('queued');
        await registerSync();
        return id;
    }

    async function remove(profile, id) {
        await change(profile, (active, device, uploads) => uploads.delete(id));
        announce('changed');
    }

    async function lock(profile) {
        if (profile && !profile.locked) {
            await change(profile, (active, device) => device.put({ ...active, snapshot: null, locked: true }, 'active'));
            announce('locked');
        }
    }

    async function request(path, options = {}) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), options.body ? 60000 : 15000);
        try {
            const response = await fetch(path, {
                ...options, credentials: 'same-origin', redirect: 'error', cache: 'no-store',
                signal: controller.signal, headers: { Accept: 'application/json', ...options.headers },
            });
            const json = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
            return { response, json };
        } finally {
            clearTimeout(timer);
        }
    }

    async function download(profile) {
        const { response, json } = await request('/pwa/snapshot');
        if ([401, 403, 419].includes(response.status)) {
            await lock(profile);
            return null;
        }
        if (!response.ok || !json?.owner || !json.snapshot || !json.csrf) throw new Error('ไม่สามารถอัปเดตข้อมูลได้');
        if (profile && json.owner !== profile.owner) {
            await clear(profile.activation);
            return null;
        }
        return json;
    }

    function saved(data, activation) {
        return {
            activation, owner: data.owner, snapshot: data.snapshot, locked: false,
            updated: Date.now(), expires: Date.now() + lifetime,
        };
    }

    async function enable() {
        const data = await download(null);
        if (!data) throw new Error('กรุณาเข้าสู่ระบบและยืนยันข้อมูลก่อนเปิดใช้งาน');
        const profile = saved(data, crypto.randomUUID());
        await transaction('readwrite', (active, device, uploads) => {
            if (active && active.owner !== profile.owner) uploads.clear();
            device.put(profile, 'active');
        });
        announce('updated');
    }

    async function deliver(profile, entry, csrf) {
        const form = new FormData();
        const extension = { 'image/png': 'png', 'image/webp': 'webp', 'image/jpeg': 'jpg' }[entry.photo.type];
        form.append('photo', entry.photo, 'steps.' + extension);
        form.append('owner', profile.owner);
        for (const key of ['provider', 'evidenceDate', 'confirmedSteps', 'ocrDate', 'ocrSteps', 'ocrConfidence']) {
            if (entry.fields[key] != null) form.append(key, entry.fields[key]);
        }
        const { response, json } = await request('/pwa/evidence', {
            method: 'POST', headers: { 'X-CSRF-TOKEN': csrf }, body: form,
        });
        if (response.ok && json?.owner === profile.owner && Number.isInteger(json.id)) {
            await remove(profile, entry.id);
            return 'sent';
        }
        if ([401, 403, 409, 419].includes(response.status)) {
            await lock(profile);
            return 'locked';
        }
        if ([413, 422].includes(response.status)) {
            const message = response.status === 413 ? 'รูปมีขนาดใหญ่เกินไป' : json?.message || 'ข้อมูลไม่ถูกต้อง กรุณาส่งรูปใหม่';
            await change(profile, (active, device, uploads) => {
                const check = uploads.get(entry.id);
                check.onsuccess = () => {
                    if (check.result) uploads.put({ ...check.result, error: message });
                };
            });
            return 'invalid';
        }
        throw new Error('ยังส่งหลักฐานไม่ได้ ระบบจะลองอีกครั้ง');
    }

    async function synchronize({ force = false, retry = false } = {}) {
        const profile = await current();
        if (!profile) return 'disabled';
        if (navigator.onLine === false) return 'offline';
        const queue = await list(profile);
        if (!force && !profile.locked && !queue.some(row => !row.error) && Date.now() - profile.updated < 60000) return 'current';
        announce('syncing');
        const data = await download(profile);
        if (!data) {
            announce('locked');
            return 'locked';
        }
        const fresh = saved(data, profile.activation);
        await change(profile, (active, device) => device.put(fresh, 'active'));
        let sent = 0;
        if (fresh.snapshot.providers) {
            for (const entry of await list(fresh)) {
                if (entry.error && !retry) continue;
                const active = await current();
                if (active?.activation !== fresh.activation || active.locked) return 'locked';
                const result = await deliver(fresh, entry, data.csrf);
                if (result === 'locked') return result;
                if (result === 'sent') sent++;
            }
        }
        if (sent) {
            const refreshed = await download(fresh);
            if (!refreshed) return 'locked';
            await change(fresh, (active, device) => device.put(saved(refreshed, fresh.activation), 'active'));
        }
        announce('updated', { sent });
        return 'updated';
    }

    function sync(options = {}) {
        if (!running) {
            const run = () => synchronize(options);
            running = (navigator.locks ? navigator.locks.request(tag, run) : run())
                .catch(error => {
                    announce('failed');
                    throw error;
                })
                .finally(() => { running = null; });
        }
        return running;
    }

    self.WellPointOffline = { current, enable, sync, list, clear, enqueue, remove, lock, tag };
})();
