@props(['level' => 'neutral'])
@php
    $text = [
        'ok' => 'text-ok',
        'watch' => 'text-watch',
        'critical' => 'text-critical',
        'neutral' => 'text-mill',
    ][$level] ?? 'text-mill';

    $dot = [
        'ok' => 'bg-ok',
        'watch' => 'bg-watch',
        'critical' => 'bg-critical',
        'neutral' => 'bg-mill',
    ][$level] ?? 'bg-mill';
@endphp

{{-- Badge status: titik warna dan teks, tanpa latar pil. Warna tidak pernah berdiri sendiri. --}}
<span {{ $attributes->class('inline-flex items-center gap-2 whitespace-nowrap type-body font-semibold '.$text) }}>
    <span class="size-2 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
    <span>{{ $slot }}</span>
</span>
