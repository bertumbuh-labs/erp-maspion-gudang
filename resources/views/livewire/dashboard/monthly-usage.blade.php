<div>
    <x-panel :title="'Pemakaian circle per gudang, '.$period.' (ton)'">
        @if (count($rows) === 0)
            <p class="type-body text-mill">Belum ada pemakaian bulan ini. Catat pemakaian pertama.</p>
        @else
            <div
                wire:key="usage-chart-{{ $warehouse }}"
                wire:ignore
                x-data="usageChart(@js($rows), @js(['current' => 'Bulan ini', 'average' => 'Rata-rata 12 bulan']))"
            >
                <div x-ref="canvas" class="h-72 w-full" role="img" aria-label="{{ $summary }}"></div>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-2 type-small" aria-hidden="true">
                <span class="inline-flex items-center gap-2"><span class="inline-block h-3 w-3 rounded-control bg-graphite"></span>Bulan ini</span>
                <span class="inline-flex items-center gap-2"><span class="inline-block h-0.5 w-5 bg-mill"></span>Rata-rata 12 bulan</span>
            </div>

            @if ($summary)
                <p class="mt-3 type-body">{{ $summary }}</p>
            @endif
        @endif
    </x-panel>
</div>
