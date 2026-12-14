/*
 * Layar tunggu dengan candaan dari developer. Muncul hanya bila permintaan ke server lebih lama dari
 * `showAfter` ms (supaya klik cepat tidak berkedip) dan bertahan minimal `minVisible` ms sesudah tampil.
 * Memuat dashboard per bagian (lazy) dan bantuan AI punya kerangka sendiri, jadi dilewati.
 */
const showAfter = 600;
const minVisible = 600;
const rotateEvery = 3500;
const ignoredComponents = ['ai-help'];
const ignoredActions = ['__lazyLoad'];

const jokes = [
    'Sabar ya, forklift datanya lagi muter balik.',
    'Menghitung ulang aluminium satu per satu… eh, tidak. Pakai rumus.',
    'Server lagi minum kopi dulu, sebentar.',
    'Stok boleh berkurang, semangat jangan.',
    'Data ini ditimbang pakai timbangan jujur.',
    'Sedang membujuk database supaya cepat. Katanya lagi mikir.',
    'Developer berjanji: tombol ini tidak akan menghapus gajimu.',
    'Hampir selesai. Beneran. Seperti "lima menit lagi" versi digital.',
    'Alloy 1100 saja bisa sabar, masa kita tidak.',
    'Mengecek apakah angka nol-nya sudah sesuai. Satu nol bisa beda sekontainer.',
    'Tarik napas dulu. Data tidak ke mana-mana.',
    'Lagi nyari kabel yang konslet di server. Bercanda, aman kok.',
    'Kalau lama, itu bukan salahmu. Mungkin salah developer. Mungkin.',
    'Ini bukan hang, ini jeda dramatis.',
    'Sedang menyusun coil supaya rapi di rak.',
    'Satu kopi, satu klik, satu data tersimpan.',
    'Stok opname hati juga perlu, tapi nanti dulu ya.',
    'Mengirim data lewat jalur tikus tercepat di server.',
    'Tenang, tidak ada yang tersimpan setengah. Semuanya atau tidak sama sekali.',
    'Bos tidak lihat. Silakan minum dulu sambil menunggu.',
];

function shuffled(list) {
    const copy = [...list];

    for (let index = copy.length - 1; index > 0; index--) {
        const other = Math.floor(Math.random() * (index + 1));

        [copy[index], copy[other]] = [copy[other], copy[index]];
    }

    return copy;
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('loadingJokes', () => ({
        visible: false,
        joke: '',
        pending: 0,
        queue: [],
        showTimer: null,
        rotateTimer: null,
        shownAt: 0,

        init() {
            window.Livewire.interceptMessage(({ message, onFinish }) => {
                if (this.isIgnored(message)) {
                    return;
                }

                this.start();
                onFinish(() => this.finish());
            });
        },

        isIgnored(message) {
            const name = message.component?.name ?? '';
            const actions = Array.from(message.actions ?? []).map((action) => action.name);

            return ignoredComponents.includes(name) || actions.some((action) => ignoredActions.includes(action));
        },

        start() {
            this.pending++;

            if (this.pending === 1 && !this.visible) {
                this.showTimer = setTimeout(() => this.open(), showAfter);
            }
        },

        finish() {
            this.pending = Math.max(0, this.pending - 1);

            if (this.pending > 0) {
                return;
            }

            clearTimeout(this.showTimer);

            if (!this.visible) {
                return;
            }

            const remaining = Math.max(0, minVisible - (Date.now() - this.shownAt));

            setTimeout(() => {
                if (this.pending === 0) {
                    this.close();
                }
            }, remaining);
        },

        open() {
            if (this.pending === 0) {
                return;
            }

            this.nextJoke();
            this.shownAt = Date.now();
            this.visible = true;
            this.rotateTimer = setInterval(() => this.nextJoke(), rotateEvery);
        },

        close() {
            clearInterval(this.rotateTimer);
            this.visible = false;
        },

        nextJoke() {
            if (this.queue.length === 0) {
                this.queue = shuffled(jokes);
            }

            this.joke = this.queue.pop();
        },
    }));
});
