import './confirm.js';
import './choices-select.js';
import './pwa.js';
import './decimal-highlight.js';
import './decimal-input.js';
import './loading-jokes.js';

/*
 * Alpine disediakan oleh Livewire. Di sini hanya komponen kecil milik aplikasi.
 */

document.addEventListener('alpine:init', () => {
    // Notifikasi (toast): kanan bawah, berwarna sesuai jenis, hilang otomatis (galat lebih lama),
    // berhenti menghitung mundur saat disorot kursor, dan bisa ditutup dengan klik.
    const toastDurations = { info: 5000, success: 5000, warning: 7000, error: 8000 };

    window.Alpine.data('toaster', (initial = []) => ({
        items: [],
        counter: 0,

        init() {
            initial.forEach((message) => this.push(message));
        },

        push(message, kind = 'info') {
            if (!message) {
                return;
            }

            kind = kind in toastDurations ? kind : 'info';

            const id = ++this.counter;
            const duration = toastDurations[kind];
            const item = { id, message, kind, duration, paused: false, remaining: duration, startedAt: 0, timer: null };

            this.items.push(item);
            this.start(this.items.find((entry) => entry.id === id));
        },

        start(item) {
            item.startedAt = Date.now();
            item.timer = setTimeout(() => this.dismiss(item.id), item.remaining);
        },

        pause(item) {
            if (item.paused) {
                return;
            }

            clearTimeout(item.timer);
            item.remaining -= Date.now() - item.startedAt;
            item.paused = true;
        },

        resume(item) {
            if (!item.paused) {
                return;
            }

            item.paused = false;
            this.start(item);
        },

        dismiss(id) {
            const item = this.items.find((entry) => entry.id === id);

            if (item) {
                clearTimeout(item.timer);
            }

            this.items = this.items.filter((entry) => entry.id !== id);
        },
    }));

    // Zoom tampilan seperti di browser: langkah 50% sampai 200%, tersimpan per browser.
    // Memakai properti CSS `zoom` di <html>, karena ukuran aplikasi ditulis dalam px.
    const zoomSteps = [50, 67, 75, 80, 90, 100, 110, 125, 150, 175, 200];

    window.Alpine.data('pageZoom', () => ({
        percent: 100,
        min: zoomSteps[0],
        max: zoomSteps[zoomSteps.length - 1],

        init() {
            const saved = parseInt(localStorage.getItem('erp.zoom'), 10);

            this.percent = zoomSteps.includes(saved) ? saved : 100;
        },

        zoomIn() {
            this.set(zoomSteps.find((step) => step > this.percent) ?? this.max);
        },

        zoomOut() {
            this.set([...zoomSteps].reverse().find((step) => step < this.percent) ?? this.min);
        },

        reset() {
            this.set(100);
        },

        set(percent) {
            this.percent = percent;

            const root = document.documentElement;

            if (percent === 100) {
                root.style.removeProperty('zoom');
                root.style.removeProperty('--page-zoom');
                localStorage.removeItem('erp.zoom');

                return;
            }

            root.style.zoom = percent / 100;
            root.style.setProperty('--page-zoom', percent / 100);
            localStorage.setItem('erp.zoom', percent);
        },
    }));

    // Grafik pemakaian per gudang (ECharts dimuat hanya saat dibutuhkan).
    window.Alpine.data('usageChart', (rows, labels) => ({
        dispose: null,

        async init() {
            const { mountUsageChart } = await import('./charts/usage-chart.js');

            this.dispose = mountUsageChart(this.$refs.canvas, rows, labels);
        },

        destroy() {
            this.dispose?.();
        },
    }));
});

// Sesi berakhir atau akun dinonaktifkan saat halaman terbuka: kembali ke login,
// bukan menampilkan galat mentah.
document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response.status === 401 || response.status === 419) {
                preventDefault();
                window.location.assign('/login');
            }
        });
    });
});
