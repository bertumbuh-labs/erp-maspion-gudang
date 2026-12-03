@props(['icon', 'label', 'confirm' => null, 'confirmTitle' => null, 'confirmLabel' => null, 'confirmDanger' => false])

{{-- Tombol aksi baris tabel: hanya ikon, nama aksi lewat tooltip dan teks untuk pembaca layar. --}}
<x-button
    {{ $attributes->class('h-8! w-8! px-0!') }}
    title="{{ $label }}"
    :confirm="$confirm"
    :confirm-title="$confirmTitle"
    :confirm-label="$confirmLabel"
    :confirm-danger="$confirmDanger"
>
    <x-icon :name="$icon" />
    <span class="sr-only">{{ $label }}</span>
</x-button>
