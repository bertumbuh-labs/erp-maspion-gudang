import Choices from 'choices.js';

/*
 * Pilihan dropdown yang bisa dicari (Choices.js) untuk form Livewire.
 *
 * - Nilai dua arah lewat $wire: pilihan dikirim ke server, nilai dari server (misalnya direset
 *   saat divisi berganti) dipantulkan kembali ke tampilan.
 * - Daftar pilihan dibuka dengan posisi fixed. Tabel baris memakai overflow-x, sehingga daftar
 *   absolute akan terpotong atau menimpa baris di bawahnya.
 */
const MIN_DROPDOWN_WIDTH = 240;
const MAX_LIST_HEIGHT = 288;
const SEARCH_BOX_HEIGHT = 52;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('choicesSelect', (model, searchable = true) => ({
        choices: null,
        reposition: null,

        init() {
            const select = this.$refs.select;

            this.choices = new Choices(select, {
                searchEnabled: searchable,
                searchPlaceholderValue: 'Cari…',
                noResultsText: 'Tidak ditemukan',
                noChoicesText: 'Tidak ada pilihan',
                itemSelectText: '',
                shouldSort: false,
                allowHTML: false,
                position: 'bottom',
                searchResultLimit: 100,
                renderChoiceLimit: -1,
            });

            select.addEventListener('change', () => {
                if (String(this.$wire.$get(model) ?? '') !== select.value) {
                    this.$wire.$set(model, select.value);
                }
            });

            this.$wire.$watch(model, (value) => {
                const next = String(value ?? '');

                if (this.choices && select.value !== next) {
                    this.choices.setChoiceByValue(next);
                }
            });

            select.addEventListener('showDropdown', () => this.openDropdown());
            select.addEventListener('hideDropdown', () => this.closeDropdown());
        },

        openDropdown() {
            this.place();
            this.reposition = () => this.place();
            window.addEventListener('scroll', this.reposition, true);
            window.addEventListener('resize', this.reposition);
        },

        closeDropdown() {
            window.removeEventListener('scroll', this.reposition, true);
            window.removeEventListener('resize', this.reposition);
            this.reposition = null;
        },

        place() {
            const container = this.$refs.select.closest('.choices');
            const dropdown = container?.querySelector('.choices__list--dropdown');
            const list = dropdown?.querySelector('.choices__list[role="listbox"]');

            if (!dropdown || !list) {
                return;
            }

            const rect = container.getBoundingClientRect();
            const below = window.innerHeight - rect.bottom;
            const openUp = below < 240 && rect.top > below;
            const space = (openUp ? rect.top : below) - 12 - (this.choices.config.searchEnabled ? SEARCH_BOX_HEIGHT : 0);

            list.style.maxHeight = `${Math.max(96, Math.min(MAX_LIST_HEIGHT, space))}px`;

            Object.assign(dropdown.style, {
                position: 'fixed',
                left: `${rect.left}px`,
                width: `${Math.max(rect.width, MIN_DROPDOWN_WIDTH)}px`,
                top: openUp ? 'auto' : `${rect.bottom + 2}px`,
                bottom: openUp ? `${window.innerHeight - rect.top + 2}px` : 'auto',
                margin: '0',
            });
        },

        destroy() {
            this.closeDropdown();
            this.choices?.destroy();
            this.choices = null;
        },
    }));
});
