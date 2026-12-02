@props([
    'variant' => 'secondary',
    'type' => 'button',
    'href' => null,
    'confirm' => null,
    'confirmTitle' => null,
    'confirmLabel' => null,
    'confirmDanger' => false,
])
@php
    $base = 'inline-flex h-10 items-center justify-center gap-2 rounded-control border px-4 type-body font-semibold whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-60';

    $variants = [
        'primary' => 'border-anodize bg-anodize text-on-anodize',
        'secondary' => 'border-rule bg-sheet text-graphite',
        'danger' => 'border-critical bg-sheet text-critical',
        'ghost' => 'border-transparent bg-transparent text-anodize',
    ];

    $classes = $base.' '.($variants[$variant] ?? $variants['secondary']);

    // Konfirmasi lewat SweetAlert2 (resources/js/confirm.js). Jangan pakai wire:confirm.
    $confirmAttributes = $confirm === null ? [] : array_filter([
        'data-confirm' => $confirm,
        'data-confirm-title' => $confirmTitle,
        'data-confirm-label' => $confirmLabel,
        'data-confirm-danger' => $variant === 'danger' || $confirmDanger ? '1' : null,
    ]);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge($confirmAttributes)->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge($confirmAttributes)->class($classes) }}>{{ $slot }}</button>
@endif
