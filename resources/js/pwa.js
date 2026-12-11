document.addEventListener('alpine:init', () => {
    window.Alpine.data('pwaStatus', () => ({
        online: navigator.onLine,
        installPrompt: null,
        updateReady: false,

        init() {
            window.addEventListener('online', () => { this.online = true; });
            window.addEventListener('offline', () => { this.online = false; });
            window.addEventListener('beforeinstallprompt', (event) => {
                event.preventDefault();
                this.installPrompt = event;
            });
            window.addEventListener('fms-pwa-update', () => { this.updateReady = true; });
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

            navigator.serviceWorker.addEventListener('controllerchange', () => {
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
