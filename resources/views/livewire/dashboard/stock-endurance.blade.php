@use('App\Support\Fmt')
@php
    $levelText = ['ok' => 'text-ok', 'watch' => 'text-watch', 'critical' => 'text-critical', 'unknown' => 'text-mill'];
    $statusLevel = ['ok' => 'ok', 'watch' => 'watch', 'critical' => 'critical', 'unknown' => 'neutral'];
@endphp

<div>
    <x-panel title="Daya tahan stok">
        @if (count($rows) === 0)
            <p class="type-body text-mill">Belum ada data stok. Input stok awal gudang untuk melihat daya tahannya.</p>
        @else
            <p class="sr-only">
                Daya tahan stok per gudang, dalam bulan pemakaian.
                @foreach ($rows as $row)
                    {{ $row->code }}: {{ $row->isKnown() ? Fmt::months($row->months()) : 'data belum cukup' }}, {{ $row->statusText($now) }}.
                @endforeach
            </p>

            <ul class="flex flex-col divide-y divide-rule">
                @foreach ($rows as $row)
                    @php
                        $level = $row->level();
                        $stockPct = min(100, $row->stockMonths() / $scale * 100);
                        $orderPct = min(100 - $stockPct, $row->onOrderMonths() / $scale * 100);
                        $reorderPct = min(100, $row->reorderMonths / $scale * 100);
                    @endphp

                    <li
                        wire:key="endurance-{{ $row->code }}"
                        class="relative py-4 first:pt-0 last:pb-0"
                        x-data="{ open: false }"
                        x-on:mouseenter="open = true"
                        x-on:mouseleave="open = false"
                        x-on:focusin="open = true"
                        x-on:focusout="open = false"
                        x-on:keydown.escape="open = false"
                    >
                        <div
                            class="grid items-center gap-x-6 gap-y-3 rounded-control md:grid-cols-[96px_200px_1fr]"
                            tabindex="0"
                            role="group"
                            aria-label="Rincian {{ $row->code }}"
                            x-on:click="open = ! open"
                        >
                            <p class="type-section-title">{{ $row->code }}</p>

                            <div>
                                @if ($row->isKnown())
                                    <p class="type-figure {{ $levelText[$level] }}">
                                        {{ Fmt::number($row->months()) }}<span class="type-section-title"> bln</span>
                                    </p>
                                @else
                                    <p class="type-figure text-mill">—<span class="type-section-title"> bln</span></p>
                                @endif
                                <x-status :level="$statusLevel[$level]" class="mt-1">{{ $row->statusText($now) }}</x-status>
                            </div>

                            <div class="relative h-4 w-full" @if (! $row->isKnown()) aria-hidden="true" @endif>
                                <div class="absolute inset-0 flex overflow-hidden rounded-control border border-rule bg-ingot">
                                    <div class="h-full bg-graphite" style="width: {{ $stockPct }}%"></div>
                                    <div class="h-full" style="width: {{ $orderPct }}%">
                                        <svg class="h-full w-full" aria-hidden="true" focusable="false">
                                            <defs>
                                                <pattern id="hatch-{{ $row->code }}" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                                                    <rect width="6" height="6" class="fill-rule" />
                                                    <line x1="0" y1="0" x2="0" y2="6" class="stroke-sheet" stroke-width="1" />
                                                </pattern>
                                            </defs>
                                            <rect width="100%" height="100%" fill="url(#hatch-{{ $row->code }})" />
                                        </svg>
                                    </div>
                                </div>
                                {{-- Titik order ulang --}}
                                <div class="absolute -top-1 -bottom-1 w-0.5 bg-anodize" style="left: {{ $reorderPct }}%" title="Titik order ulang"></div>
                            </div>
                        </div>

                        {{-- Rincian saat kursor di atas baris, fokus, atau diketuk --}}
                        <div
                            x-show="open"
                            x-cloak
                            class="absolute top-full left-0 z-10 mt-1 w-full max-w-sm rounded-panel border border-rule bg-sheet p-4 shadow-overlay md:left-[120px]"
                        >
                            @if ($row->isKnown())
                                <dl class="grid grid-cols-[1fr_auto] gap-x-6 gap-y-1 type-body">
                                    <dt>Stok gudang</dt>
                                    <dd class="num text-right">{{ Fmt::tons($row->stockTons) }}</dd>

                                    @foreach ($row->onOrder as $order)
                                        <dt>Sisa order {{ $order['supplier'] }}</dt>
                                        <dd class="num text-right">{{ Fmt::tons($order['tons']) }}</dd>
                                    @endforeach

                                    <dt>Pemakaian rata-rata</dt>
                                    <dd class="num text-right">{{ Fmt::tons($row->avgMonthlyTons) }} per bulan</dd>

                                    <dt>Titik order ulang</dt>
                                    <dd class="num text-right">{{ Fmt::months($row->reorderMonths) }} ({{ Fmt::tons($row->reorderMonths * $row->avgMonthlyTons) }})</dd>
                                </dl>
                            @else
                                <p class="type-body">Data {{ $row->code }} belum cukup. Daya tahan dihitung setelah stok awal dicatat dan pemakaian tercatat minimal 3 bulan.</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 type-small" aria-hidden="true">
                <span class="inline-flex items-center gap-2"><span class="inline-block h-3 w-6 rounded-control bg-graphite"></span>Stok gudang</span>
                <span class="inline-flex items-center gap-2">
                    <svg class="h-3 w-6 rounded-control border border-rule" focusable="false">
                        <defs>
                            <pattern id="hatch-legend" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                                <rect width="6" height="6" class="fill-rule" />
                                <line x1="0" y1="0" x2="0" y2="6" class="stroke-sheet" stroke-width="1" />
                            </pattern>
                        </defs>
                        <rect width="100%" height="100%" fill="url(#hatch-legend)" />
                    </svg>
                    Sisa order
                </span>
                <span class="inline-flex items-center gap-2"><span class="inline-block h-4 w-0.5 bg-anodize"></span>Titik order ulang</span>
            </div>
        @endif
    </x-panel>
</div>
