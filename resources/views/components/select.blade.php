@props(['label', 'name', 'error' => null, 'hideLabel' => false, 'required' => false])
@php
    $id = $attributes->get('id', 'f-'.str_replace(['.', '_'], '-', $name));
@endphp

<div {{ $attributes->only('class') }}>
    <label for="{{ $id }}" @class(['mb-1 block type-body font-semibold', 'sr-only' => $hideLabel])>{{ $label }}@if ($required) <x-required-mark />@endif</label>

    <select
        id="{{ $id }}"
        name="{{ $name }}"
        @if ($error) aria-invalid="true" @endif
        @if ($required) aria-required="true" @endif
        {{ $attributes->except(['class', 'id'])->class('h-10 w-full rounded-control border bg-sheet px-3 type-body text-graphite '.($error ? 'border-critical' : 'border-rule')) }}
    >
        {{ $slot }}
    </select>

    @if ($error)
        <p class="mt-1 flex items-start gap-1 type-small text-critical!" role="alert">
            <x-icon name="circle-alert" class="mt-0.5 shrink-0" />
            <span>{{ $error }}</span>
        </p>
    @endif
</div>
