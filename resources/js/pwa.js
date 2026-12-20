const offline = () => window.WellPointOffline;
const pageOwner = () => document.querySelector('meta[name="wellpoint-owner"]')?.content;

async function synchronize(force = false) {
    try {
        const profile = await offline()?.current();
        if (!profile) return;
        if (!pageOwner()) return await offline().lock(profile);
        // A tab can still show a previous account. The server confirms the current owner.
        await offline().sync({ force: force || profile.owner !== pageOwner() });
    } catch {
        // Storage may be disabled or the connection may have dropped.
    }
}

window.addEventListener('online', () => synchronize(true));
document.addEventListener('click', event => {
    if (navigator.onLine || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest('a[href]');
    if (!link?.hasAttribute('wire:navigate') || link.origin !== location.origin || !pageOwner()) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    location.assign('/offline.html' + (link.pathname === '/steps/evidence' ? '#evidence' : ''));
}, true);
window.addEventListener('pageshow', event => {
    if (event.persisted) window.location.reload();
    else synchronize();
});
document.addEventListener('livewire:navigated', () => synchronize());
document.addEventListener('visibilitychange', () => {
    if (!document.hidden && pageOwner()) synchronize();
});
setInterval(() => {
    if (navigator.onLine && !document.hidden && pageOwner()) synchronize();
}, 60000);

document.addEventListener('submit', async event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || new URL(form.action).pathname !== '/logout' || !offline()) return;
    event.preventDefault();
    try {
        const profile = await offline().current();
        if (profile && (await offline().list(profile)).length &&
            !confirm('ยังมีหลักฐานในคิว การออกจากระบบจะลบรูปที่ยังไม่ได้ส่ง ออกจากระบบหรือไม่')) return;
        await offline().clear();
    } catch {
        alert('ไม่สามารถตรวจสอบข้อมูลออฟไลน์ได้ หากใช้เครื่องร่วมกัน กรุณาล้างข้อมูลเว็บไซต์ในเบราว์เซอร์');
    }
    HTMLFormElement.prototype.submit.call(form);
}, true);

document.addEventListener('alpine:init', () => {
    window.Alpine.data('pwaStatus', () => ({
        online: navigator.onLine,
        syncLabel: '',
        ready: false,
        installPrompt: null,
        updateReady: false,

        init() {
            this.updateQueue();
            this.events = new AbortController();
            const options = { signal: this.events.signal };
            window.addEventListener('online', () => { this.online = true; }, options);
            window.addEventListener('offline', () => { this.online = false; }, options);
            window.addEventListener('wellpoint-offline', event => this.updateQueue(event.detail), options);
            window.addEventListener('beforeinstallprompt', (event) => {
                event.preventDefault();
                this.installPrompt = event;
            }, options);
            window.addEventListener('fms-pwa-update', () => { this.updateReady = true; }, options);
        },

        destroy() {
            this.events?.abort();
            clearTimeout(this.hide);
        },

        async updateQueue(detail = {}) {
            clearTimeout(this.hide);
            if (detail.type === 'syncing') {
                this.syncLabel = 'กำลังซิงก์ข้อมูล';
                return;
            }
            try {
                const profile = await offline()?.current();
                this.ready = Boolean(profile && profile.owner === pageOwner() && !profile.locked);
                if (!this.ready) {
                    this.syncLabel = profile?.locked ? 'กรุณาเข้าสู่ระบบอีกครั้งเพื่อซิงก์' : '';
                    return;
                }
                const rows = await offline().list(profile);
                if (rows.some(row => row.error)) this.syncLabel = 'ส่งหลักฐานไม่สำเร็จ ตรวจสอบคิว';
                else if (rows.length) this.syncLabel = 'รอส่งหลักฐาน ' + rows.length + ' รายการ';
                else if (detail.sent) this.syncLabel = 'ส่งแล้ว ' + detail.sent + ' รายการ รอผู้ดูแลตรวจสอบ';
                else this.syncLabel = detail.type === 'failed' ? 'ยังซิงก์ข้อมูลไม่ได้' : '';
                if (!rows.length) this.hide = setTimeout(() => { this.syncLabel = ''; }, 5000);
            } catch {
                this.syncLabel = '';
            }
        },

        async install() {
            if (!this.installPrompt) return;
            await this.installPrompt.prompt();
            this.installPrompt = null;
        },

        update() {
            window.fmsPwaRegistration?.waiting?.postMessage({ type: 'SKIP_WAITING' });
        },
    }));
});

if ('serviceWorker' in navigator) {
    window.addEventListener('load', async () => {
        try {
            const registration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
            window.fmsPwaRegistration = registration;
            let refreshing = false;

            const wasControlled = Boolean(navigator.serviceWorker.controller);
            navigator.serviceWorker.addEventListener('controllerchange', () => {
                if (!wasControlled) return;
                if (refreshing) return;
                refreshing = true;
                window.location.reload();
            });

            const signalUpdate = () => window.dispatchEvent(new CustomEvent('fms-pwa-update'));
            if (registration.waiting) signalUpdate();

            registration.addEventListener('updatefound', () => {
                const worker = registration.installing;
                worker?.addEventListener('statechange', () => {
                    if (worker.state === 'installed' && navigator.serviceWorker.controller) signalUpdate();
                });
            });
        } catch (error) {
            console.warn('Service worker registration failed.', error);
        }
    });
}
