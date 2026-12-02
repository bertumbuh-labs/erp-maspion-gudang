{{-- Kerangka abu-abu sederhana selagi bagian dimuat. Tanpa spinner. --}}
<div>
    <x-panel :title="$title" aria-busy="true">
        <div class="flex flex-col gap-3" aria-hidden="true">
            @for ($i = 0; $i < $rows; $i++)
                <div class="h-8 rounded-control bg-ingot"></div>
            @endfor
        </div>
        <p class="sr-only" role="status">Memuat {{ $title }}…</p>
    </x-panel>
</div>
