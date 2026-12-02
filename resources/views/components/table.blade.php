@props(['caption' => null, 'maxHeight' => null])

{{-- Tabel lebar digulir di dalam panelnya, bukan di halaman. --}}
<div
    {{ $attributes->class('overflow-x-auto') }}
    @if ($maxHeight) style="max-height: {{ $maxHeight }}; overflow-y: auto;" @endif
    tabindex="0"
    role="region"
    @if ($caption) aria-label="{{ $caption }}" @endif
>
    <table class="data-table">
        @if ($caption)
            <caption class="sr-only">{{ $caption }}</caption>
        @endif
        {{ $slot }}
    </table>
</div>
