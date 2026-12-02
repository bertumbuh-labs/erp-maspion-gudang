/*
 * Konfirmasi tindakan memakai SweetAlert2. Aturan baku aplikasi: dilarang memakai
 * confirm(), alert(), prompt(), atau wire:confirm bawaan browser/Livewire.
 *
 * Pakai lewat <x-button confirm="Pesan" ...>, yang menghasilkan atribut data-confirm*.
 * Tindakan asli (wire:click atau submit) hanya berjalan setelah pengguna menyetujui.
 */

const DEFAULTS = {
    title: 'Lanjutkan?',
    label: 'Ya, lanjutkan',
    cancelLabel: 'Batal',
};

let Swal = null;

async function loadSwal() {
    Swal ??= (await import('sweetalert2')).default;

    return Swal;
}

export async function confirmAction({ message, title = DEFAULTS.title, label = DEFAULTS.label, danger = false }) {
    const swal = await loadSwal();

    const result = await swal.fire({
        title,
        text: message,
        showCancelButton: true,
        confirmButtonText: label,
        cancelButtonText: DEFAULTS.cancelLabel,
        reverseButtons: true,
        focusCancel: danger,
        buttonsStyling: false,
        showClass: { popup: '', backdrop: '', icon: '' },
        hideClass: { popup: '', backdrop: '', icon: '' },
        customClass: {
            popup: 'app-swal',
            title: 'app-swal-title',
            htmlContainer: 'app-swal-text',
            actions: 'app-swal-actions',
            confirmButton: danger ? 'app-swal-btn app-swal-btn-danger' : 'app-swal-btn app-swal-btn-primary',
            cancelButton: 'app-swal-btn app-swal-btn-secondary',
        },
    });

    return result.isConfirmed;
}

// Tangkap klik sebelum Livewire/Alpine: tahan dulu, tanya, lalu ulangi klik bila disetujui.
document.addEventListener(
    'click',
    (event) => {
        const trigger = event.target instanceof Element ? event.target.closest('[data-confirm]') : null;

        if (!trigger || trigger.dataset.confirmed === '1') {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        confirmAction({
            message: trigger.dataset.confirm,
            title: trigger.dataset.confirmTitle || undefined,
            label: trigger.dataset.confirmLabel || undefined,
            danger: trigger.dataset.confirmDanger === '1',
        }).then((approved) => {
            if (!approved) {
                return;
            }

            trigger.dataset.confirmed = '1';
            trigger.click();
            delete trigger.dataset.confirmed;
        });
    },
    true,
);
