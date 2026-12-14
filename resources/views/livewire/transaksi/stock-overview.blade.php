<div>
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="type-page-title">Stok</h1>
            <p class="type-small mt-1">Dihitung dari buku stok. Stok good dipakai untuk menghitung ketahanan, stok reject dipisah.</p>
        </div>
        <x-refresh-button />
    </header>

    <x-panel>
        <div class="mb-4 flex flex-wrap items-end gap-4">
            <x-input label="Cari bahan" name="search" type="search" wire:model.live.debounce.300ms="search" class="w-full sm:w-72" autocomplete="off" />
            <x-select label="Gudang" name="warehouse" wire:model.live="warehouse" class="w-full sm:w-40">
                <option value="">Semua</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}">{{ $warehouse->code }}</option>
                @endforeach
            </x-select>
            <x-select label="Status" name="status" wire:model.live="status" class="w-full sm:w-48">
                <option value="">Semua</option>
                @foreach ($statuses as $value => [$level, $label])
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-select>
            <label class="flex h-10 items-center gap-2 type-body">
                <input type="checkbox" wire:model.live="showEmpty" class="size-4">
                Tampilkan bahan tanpa stok
            </label>
            <div class="ml-auto flex flex-wrap items-center gap-2">
                <p class="type-small mr-2">{{ $rows->total() }} baris</p>
                @foreach ($exportUrls as $link)
                    <x-button :href="$link['url']">
                        <x-icon :name="$link['icon']" />
                        {{ $link['label'] }}
                    </x-button>
                @endforeach
            </div>
        </div>

        <x-table caption="Stok per gudang dan bahan">
            <thead>
                <tr>
                    <th scope="col">Gudang</th>
                    <th scope="col">Bahan</th>
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Stok good (kg)') }}</th>
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Reject (kg)') }}</th>
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Order jalan (kg)') }}</th>
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Rata-rata/bulan (kg)') }}</th>
                    <th scope="col" class="text-right">Ketahanan (bulan)</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    @php
                        [$level, $label] = $statuses[$row->status] ?? ['neutral', $row->status];
                        $perPiece = $row->weight_per_piece_kg === null ? null : (float) $row->weight_per_piece_kg;
                    @endphp
                    <tr wire:key="stk-{{ $row->warehouse_id }}-{{ $row->material_id }}">
                        <td class="font-semibold">{{ $row->warehouse_code }}</td>
                        <td>
                            <a href="{{ route('trx.stock-card', ['gudang' => $row->warehouse_id, 'bahan' => $row->material_id]) }}" class="text-anodize underline">{{ $row->material_name }}</a>
                            <span class="block type-small">{{ $row->material_code }}</span>
                        </td>
                        <td @class(['num text-right', 'font-semibold text-critical' => (float) $row->stock_good_kg < 0])>{{ \App\Support\Fmt::weightRowNumber((float) $row->stock_good_kg, $perPiece) }}</td>
                        <td @class(['num text-right', 'text-critical' => (float) $row->stock_reject_kg < 0])>{{ \App\Support\Fmt::weightRowNumber((float) $row->stock_reject_kg, $perPiece) }}</td>
                        <td class="num text-right">{{ \App\Support\Fmt::weightRowNumber((float) $row->open_order_kg, $perPiece) }}</td>
                        <td class="num text-right">{{ $row->avg_monthly_kg === null ? '—' : \App\Support\Fmt::weightRowNumber((float) $row->avg_monthly_kg, $perPiece) }}</td>
                        <td class="num text-right">{{ $row->runway_months === null ? '—' : number_format((float) $row->runway_months, 1, ',', '.') }}</td>
                        <td><x-status :level="$level">{{ $label }}</x-status></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-mill">Belum ada stok yang cocok. Stok muncul setelah penerimaan atau saldo awal final.</td>
                    </tr>
                @endforelse
            </tbody>
        </x-table>

        <div class="mt-4">{{ $rows->links() }}</div>
    </x-panel>
</div>
