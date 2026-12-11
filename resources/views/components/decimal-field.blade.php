@props([
    'step' => null,
    'min' => null,
])
@php
    /*
     * Kolom angka berformat Indonesia (1.245,5). Atribut wire:model dipasang di pembungkus dan dibaca
     * lewat x-modelable, jadi Livewire tetap menerima nilai mentah ("1245.5"). Lihat resources/js/decimal-input.js.
     * Jumlah desimal mengikuti `step` (1 = bilangan bulat, kosong atau "any" = sampai 6 desimal).
     * Nilai negatif tidak diterima bila `min` sudah 0 atau lebih.
     */
    $step = $step === null ? 'any' : (string) $step;
    $decimals = 6;

    if (is_numeric($step)) {
        $parts = explode('.', $step);
        $decimals = isset($parts[1]) ? strlen(rtrim($parts[1], '0')) : 0;
    }

    $allowsNegative = ! (is_numeric($min) && (float) $min >= 0);
@endphp

<div
    class="contents"
    x-data="decimalInput(@js(['decimals' => $decimals, 'negative' => $allowsNegative]))"
    x-modelable="value"
    {{ $attributes->whereStartsWith('wire:model') }}
>
    <input
        type="text"
        inputmode="{{ $decimals > 0 ? 'decimal' : 'numeric' }}"
        autocomplete="off"
        x-ref="input"
        x-on:input="onInput()"
        x-on:keydown="onKeydown($event)"
        x-on:paste="onPaste($event)"
        x-on:blur="onBlur()"
        {{ $attributes->whereDoesntStartWith('wire:model') }}
    >
</div>
