/*
 * Service worker minimal agar aplikasi dapat dipasang sebagai PWA.
 * Sengaja tidak menyimpan cache: data ERP bersifat sesi dan harus selalu dari server.
 */
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', () => {
    // Semua permintaan diteruskan apa adanya ke jaringan.
});
