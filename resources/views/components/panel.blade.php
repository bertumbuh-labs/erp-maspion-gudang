@props(['title' => null])

<section {{ $attributes->class('rounded-panel border border-rule bg-sheet p-6') }}>
    @if ($title || isset($actions))
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2">
            @if ($title)
                <h2 class="type-section-title">{{ $title }}</h2>
            @endif
            @isset($actions)
                <div class="flex items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    {{ $slot }}
</section>
