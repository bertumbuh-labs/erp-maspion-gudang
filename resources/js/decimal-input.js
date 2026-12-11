import { canonicalizePaste, caretFor, formatRaw, parseTyping, sameNumber, significantBefore } from './decimal-format.js';

/*
 * Kolom isian angka berformat Indonesia: titik untuk ribuan, koma untuk desimal ("1.245,5").
 *
 * Dipakai lewat <x-decimal-field>. Kolom yang terlihat adalah <input type="text">, sedangkan nilai
 * yang dibaca Livewire (wire:model pada pembungkus, lewat x-modelable) adalah nilai mentah dengan titik
 * desimal ("1245.5"). Dengan begitu validasi, konversi satuan, dan tes di server tidak berubah.
 *
 * Aturan pengetikan:
 * - Titik yang diketik dianggap koma (pengguna keyboard Inggris), titik ribuan disisipkan otomatis.
 * - Backspace dan Delete melompati titik ribuan.
 * - Tempel: lihat canonicalizePaste() di decimal-format.js. Teks yang bukan angka ditolak.
 * - Saat server mengubah nilainya (mis. ganti satuan kg/ton), kolom ikut diperbarui, kecuali nilainya
 *   sama dengan yang sedang diketik.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('decimalInput', (options = {}) => ({
        value: '',
        decimals: options.decimals ?? 6,
        negative: options.negative ?? true,
        shown: '',

        init() {
            this.$watch('value', (value) => this.fromServer(value));
        },

        get field() {
            return this.$refs.input;
        },

        parse(text) {
            return parseTyping(text, { decimals: this.decimals, negative: this.negative });
        },

        fromServer(value) {
            const field = this.field;

            if (!field) {
                return;
            }

            if (document.activeElement === field && sameNumber(this.parse(field.value).raw, value)) {
                return;
            }

            this.show(formatRaw(value, this.decimals));
        },

        show(text) {
            if (this.field.value !== text) {
                this.field.value = text;
            }

            this.shown = text;
        },

        /** Terapkan teks baru ke kolom, jaga posisi kursor, dan teruskan nilai mentahnya. */
        apply(text, caret) {
            const field = this.field;
            const parsed = this.parse(text);
            const position = caretFor(parsed.display, significantBefore(text, caret), text.slice(0, caret).includes('-'));

            this.show(parsed.display);
            field.setSelectionRange(position, position);
            this.value = parsed.raw;
        },

        onInput() {
            const field = this.field;
            let text = field.value;
            const caret = field.selectionStart ?? text.length;

            // Satu karakter titik yang baru disisipkan di kursor dianggap koma desimal.
            if (this.decimals > 0 && text.length === this.shown.length + 1 && text[caret - 1] === '.') {
                text = text.slice(0, caret - 1) + ',' + text.slice(caret);
            }

            this.apply(text, caret);
        },

        onKeydown(event) {
            const field = this.field;
            const position = field.selectionStart;

            if (position !== field.selectionEnd) {
                return;
            }

            if (event.key === 'Backspace' && field.value[position - 1] === '.') {
                event.preventDefault();
                field.setSelectionRange(position - 1, position - 1);
            } else if (event.key === 'Delete' && field.value[position] === '.') {
                event.preventDefault();
                field.setSelectionRange(position + 1, position + 1);
            }
        },

        onPaste(event) {
            event.preventDefault();

            const pasted = canonicalizePaste(event.clipboardData?.getData('text') ?? '');

            if (pasted === null) {
                return;
            }

            const field = this.field;
            const start = field.selectionStart ?? field.value.length;
            const end = field.selectionEnd ?? start;
            const text = field.value.slice(0, start) + pasted + field.value.slice(end);

            this.apply(text, start + pasted.length);
        },

        onBlur() {
            this.show(formatRaw(this.parse(this.field.value).raw, this.decimals));
        },
    }));
});
