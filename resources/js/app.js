import './confirm.js';
import './choices-select.js';

/*
 * Alpine disediakan oleh Livewire. Di sini hanya komponen kecil milik aplikasi.
 */

document.addEventListener('alpine:init', () => {
    // Notifikasi (toast): kanan bawah, hilang setelah 5 detik, bisa ditutup.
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

            const id = ++this.counter;
            this.items.push({ id, message, kind });
            setTimeout(() => this.dismiss(id), 5000);
        },

        dismiss(id) {
            this.items = this.items.filter((item) => item.id !== id);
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
