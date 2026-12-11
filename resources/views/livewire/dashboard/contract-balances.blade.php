@use('App\Support\Fmt')
@php
    $columns = [
        ['key' => 'contract', 'label' => 'Kontrak', 'num' => false],
        ['key' => 'supplier', 'label' => 'Supplier', 'num' => false],
        ['key' => 'warehouse', 'label' => 'Gudang', 'num' => false],
        ['key' => 'ordered_on', 'label' => 'Tanggal order', 'num' => false],
        ['key' => 'ordered_t', 'label' => 'Order (t)', 'num' => true],
        ['key' => 'received_t', 'label' => 'Diterima (t)', 'num' => true],
        ['key' => 'remaining_t', 'label' => 'Sisa (t)', 'num' => true],
        ['key' => 'percent', 'label' => '% diterima', 'num' => false],
    ];
@endphp

<div>
    <x-panel title="Sisa order per kontrak">
        @if ($rows->isEmpty())
            <p class="type-body text-mill">Belum ada order yang berjalan. Catat order pertama.</p>
        @else
            <dl class="mb-4 flex flex-wrap gap-x-8 gap-y-2">
                @foreach ($suppliers as $supplier => $remaining)
                    <div wire:key="supplier-{{ $supplier }}">
                        <dt class="type-small">Sisa order {{ $supplier }}</dt>
                        <dd class="type-section-title num">{{ Fmt::tons($remaining) }}</dd>
                    </div>
                @endforeach
            </dl>

            <x-table caption="Sisa order per kontrak, diurutkan menurut kolom terpilih">
                <thead>
                    <tr>
                        @foreach ($columns as $column)
                            <th
                                scope="col"
                                @class(['num' => $column['num']])
                                @if ($sortBy === $column['key']) aria-sort="{{ $sortDir === 'asc' ? 'ascending' : 'descending' }}" @endif
                            >
                                <button type="button" wire:click="sort('{{ $column['key'] }}')" class="inline-flex h-8 items-center gap-1 rounded-control font-semibold">
                                    {{ $column['label'] }}
                                    @if ($sortBy === $column['key'])
                                        <x-icon :name="$sortDir === 'asc' ? 'chevron-up' : 'chevron-down'" />
                                    @endif
                                </button>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr wire:key="contract-{{ $row['contract'] }}-{{ $row['warehouse'] }}">
                            <td class="whitespace-nowrap">{{ $row['contract'] }}</td>
                            <td>{{ $row['supplier'] }}</td>
                            <td>{{ $row['warehouse'] }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ Fmt::date($row['ordered_on']) }}</td>
                            <td class="num">{{ Fmt::number($row['ordered_t']) }}</td>
                            <td class="num">{{ Fmt::number($row['received_t']) }}</td>
                            <td class="num font-semibold">{{ Fmt::number($row['remaining_t']) }}</td>
                            <td>
                                <div class="flex items-center gap-2">
                                    <div class="h-2 w-16 overflow-hidden rounded-control bg-ingot" aria-hidden="true">
                                        <div class="h-full bg-graphite" style="width: {{ $row['percent'] }}%"></div>
                                    </div>
                                    <span class="num whitespace-nowrap">{{ Fmt::percent($row['percent']) }}</span>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
        @endif
    </x-panel>
</div>
