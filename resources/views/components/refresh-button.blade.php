@props(['confirm' => null])
{{-- Muat ulang halaman secara manual. Isi $confirm bila halaman punya isian yang belum disimpan. --}}
<x-button
    type="button"
    :confirm="$confirm"
    confirm-title="Muat ulang halaman?"
    confirm-label="Ya, muat ulang"
    x-on:click="window.location.reload()"
    title="Muat ulang halaman"
>
    <x-icon name="refresh-cw" />
    Muat ulang
</x-button>
