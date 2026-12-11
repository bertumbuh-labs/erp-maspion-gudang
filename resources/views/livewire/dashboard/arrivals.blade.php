@use('App\Support\Fmt')
@use('Carbon\CarbonImmutable')

<div>
    <x-panel title="Kedatangan 30 hari">
        @if ($groups->isEmpty() && $overdue->isEmpty())
            <p class="type-body text-mill">Belum ada kiriman yang dijadwalkan tiba dalam 30 hari.</p>
        @else
            <div class="flex flex-col gap-4">
                @if ($overdue->isNotEmpty())
                    <section wire:key="arrival-overdue" aria-labelledby="arrival-overdue">
                        <h3 id="arrival-overdue" class="mb-1 type-body font-semibold text-critical">Terlambat, belum diterima</h3>
                        <ul class="divide-y divide-rule border-t border-rule">
                            @foreach ($overdue as $row)
                                <li class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 py-2 type-body">
                                    <span>{{ $row['contract'] }} · {{ $row['supplier'] }} · {{ $row['warehouse'] }}<span class="num text-mill"> · jadwal {{ Fmt::date($row['date']) }}</span></span>
                                    <span class="num whitespace-nowrap">{{ Fmt::tons($row['tons']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @foreach ($groups as $date => $rows)
                    <section wire:key="arrival-{{ $date }}" aria-labelledby="arrival-{{ $date }}">
                        <h3 id="arrival-{{ $date }}" class="mb-1 type-body font-semibold num">{{ Fmt::date(CarbonImmutable::parse($date)) }}</h3>
                        <ul class="divide-y divide-rule border-t border-rule">
                            @foreach ($rows as $row)
                                <li class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 py-2 type-body">
                                    <span>{{ $row['contract'] }} · {{ $row['supplier'] }} · {{ $row['warehouse'] }}</span>
                                    <span class="num whitespace-nowrap">{{ Fmt::tons($row['tons']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        @endif
    </x-panel>
</div>
