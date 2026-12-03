@php
    $fmt = fn (float $kg) => \App\Support\Fmt::weight($kg, 2);
    $overSource = $extra['scrap'] < -0.0005;
@endphp

<x-panel title="Ringkasan konversi">
    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <dt class="type-small">Stok bahan asal pada tanggal ini</dt>
            <dd class="type-body num">{{ $extra['available'] === null ? '—' : $fmt($extra['available']) }}</dd>
        </div>
        <div>
            <dt class="type-small">Berat bahan asal</dt>
            <dd class="type-body num">{{ $fmt($extra['source']) }}</dd>
        </div>
        <div>
            <dt class="type-small">Jumlah berat hasil</dt>
            <dd class="type-body num">{{ $fmt($extra['results']) }}</dd>
        </div>
        <div>
            <dt class="type-small">Afalan (asal dikurangi hasil)</dt>
            <dd class="type-body num font-semibold @if ($overSource) text-critical @endif">
                {{ $fmt($extra['scrap']) }}
                @unless ($overSource)
                    <span class="font-normal">({{ \App\Support\Fmt::number($extra['scrapPercent'], 1) }}%)</span>
                @endunless
            </dd>
        </div>
    </dl>

    @if ($overSource)
        <p class="mt-3 flex items-start gap-1 type-small text-critical!" role="alert">
            <x-icon name="circle-alert" class="mt-0.5 shrink-0" />
            <span>Jumlah berat hasil melebihi berat bahan asal.</span>
        </p>
    @else
        <p class="mt-3 type-small">Afalan tidak masuk stok dan tidak dihitung sebagai pemakaian. Stok bahan asal berkurang sebesar berat asal, stok bahan hasil bertambah sebesar berat hasil.</p>
    @endif
</x-panel>
