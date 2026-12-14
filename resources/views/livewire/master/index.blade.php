<div>
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="type-page-title">Master data</h1>
        <x-refresh-button />
    </header>

    <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($entries as $entry)
            <li>
                <a href="{{ route($entry['route']) }}" class="block h-full rounded-panel border border-rule bg-sheet p-6 hover:border-anodize">
                    <span class="flex items-baseline justify-between gap-4">
                        <span class="type-section-title">{{ $entry['title'] }}</span>
                        <span class="num type-body font-semibold">{{ $entry['count'] }} aktif</span>
                    </span>
                    <span class="type-small mt-1 block">{{ $entry['description'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</div>
