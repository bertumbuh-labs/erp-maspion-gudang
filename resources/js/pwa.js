/*
 * PWA: pendaftaran service worker dan tombol "Pasang aplikasi" di halaman login.
 * Peristiwa beforeinstallprompt bisa muncul sebelum Alpine siap, jadi ditangkap di sini lebih dulu.
 */

const state = {
    prompt: null,
    installed: false,
    listeners: new Set(),
};

const notify = () => state.listeners.forEach((listener) => listener());

const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

const isIosSafari = () => {
    const agent = window.navigator.userAgent;
    const isIos = /iphone|ipad|ipod/i.test(agent) || (agent.includes('Macintosh') && window.navigator.maxTouchPoints > 1);

    return isIos && /safari/i.test(agent) && !/crios|fxios|edgios/i.test(agent);
};

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
    });
}

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    state.prompt = event;
    notify();
});

window.addEventListener('appinstalled', () => {
    state.prompt = null;
    state.installed = true;
    notify();
    window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Aplikasi berhasil dipasang.', kind: 'success' } }));
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('pwaInstall', () => ({
        available: false,

        init() {
            const sync = () => {
                this.available = !state.installed && !isStandalone() && (state.prompt !== null || isIosSafari());
            };

            state.listeners.add(sync);
            sync();
        },

        destroy() {
            state.listeners.clear();
        },

        async install() {
            if (state.prompt === null) {
                window.dispatchEvent(new CustomEvent('toast', {
                    detail: { message: 'Ketuk tombol Bagikan di Safari, lalu pilih "Tambah ke Layar Utama".' },
                }));

                return;
            }

            const prompt = state.prompt;
            state.prompt = null;
            this.available = false;

            await prompt.prompt();
            const { outcome } = await prompt.userChoice;

            if (outcome === 'dismissed') {
                window.dispatchEvent(new CustomEvent('toast', { detail: { message: 'Pemasangan dibatalkan.' } }));
            }
        },
    }));
});
