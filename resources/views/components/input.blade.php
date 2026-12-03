@props([
    'label',
    'name',
    'type' => 'text',
    'error' => null,
    'hint' => null,
    'required' => false,
])
@php
    $id = $attributes->get('id', 'f-'.str_replace(['.', '_'], '-', $name));
    $describedBy = collect([$error ? $id.'-error' : null, $hint ? $id.'-hint' : null])->filter()->implode(' ');
    $isPassword = $type === 'password';
@endphp

<div {{ $attributes->only('class') }} @if ($isPassword) x-data="{ shown: false }" @endif>
    <label for="{{ $id }}" class="mb-1 block type-body font-semibold">{{ $label }}@if ($required) <x-required-mark />@endif</label>

    <div class="relative">
        @if ($isPassword)
            <input
                id="{{ $id }}"
                name="{{ $name }}"
                :type="shown ? 'text' : 'password'"
                type="password"
                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                @if ($error) aria-invalid="true" @endif
                @if ($required) aria-required="true" @endif
                {{ $attributes->except(['class', 'id'])->class('h-10 w-full rounded-control border bg-sheet px-3 pr-11 type-body text-graphite '.($error ? 'border-critical' : 'border-rule')) }}
            >
            <button
                type="button"
                class="absolute inset-y-0 right-0 flex w-10 items-center justify-center rounded-control text-mill"
                x-on:click="shown = ! shown"
                x-bind:aria-pressed="shown.toString()"
                x-bind:aria-label="shown ? 'Sembunyikan password' : 'Tampilkan password'"
                aria-label="Tampilkan password"
            >
                <span x-show="! shown"><x-icon name="eye" :size="20" /></span>
                <span x-show="shown" x-cloak><x-icon name="eye-off" :size="20" /></span>
            </button>
        @else
            <input
                id="{{ $id }}"
                name="{{ $name }}"
                type="{{ $type }}"
                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                @if ($error) aria-invalid="true" @endif
                @if ($required) aria-required="true" @endif
                {{ $attributes->except(['class', 'id'])->class('h-10 w-full rounded-control border bg-sheet px-3 type-body text-graphite '.($error ? 'border-critical' : 'border-rule')) }}
            >
        @endif
    </div>

    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1 type-small">{{ $hint }}</p>
    @endif

    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 flex items-start gap-1 type-small text-critical!" role="alert">
            <x-icon name="circle-alert" class="mt-0.5 shrink-0" />
            <span>{{ $error }}</span>
        </p>
    @endif
</div>
