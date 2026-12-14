<div>
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="type-page-title">Kartu stok</h1>
            <p class="type-small mt-1">Riwayat semua gerakan satu bahan di satu gudang, dengan saldo berjalan. Jurnal pembalik ditandai.</p>
        </div>
        <x-refresh-button />
    </header>

    <x-panel class="mb-6">
        <div class="flex flex-wrap items-end gap-4">
            <x-select label="Gudang" name="warehouse" wire:model.live="warehouse" class="w-full sm:w-48">
                <option value="">Pilih gudang…</option>
                @foreach ($warehouses as $option)
                    <option value="{{ $option->id }}">{{ $option->code }} · {{ $option->name }}</option>
                @endforeach
            </x-select>

            <div class="w-full sm:w-96">
                <p class="mb-1 type-body font-semibold">Bahan</p>
                <livewire:transaksi.material-picker wire:model.live="material" key="card-material" />
            </div>

            <x-select label="Status stok" name="stockStatus" wire:model.live="stockStatus" class="w-full sm:w-36">
                <option value="all">Semua (good + reject)</option>
                <option value="good">Good</option>
                <option value="reject">Reject</option>
            </x-select>
            <x-input label="Dari tanggal" name="from" type="date" wire:model.live="from" class="w-full sm:w-44" />
            <x-input label="Sampai tanggal" name="to" type="date" wire:model.live="to" class="w-full sm:w-44" />
        </div>
    </x-panel>

    @if ($card === null)
        <x-panel>
            <p class="type-body text-mill">Pilih gudang dan bahan untuk melihat kartu stoknya.</p>
        </x-panel>
    @else
        @php($perPiece = $selectedMaterial?->weight_per_piece_kg === null ? null : (float) $selectedMaterial->weight_per_piece_kg)
        <x-panel :title="$selectedMaterial?->display_name">
            <div class="mb-4 flex flex-wrap items-center justify-end gap-2">
                @foreach ($exportUrls as $link)
                    <x-button :href="$link['url']">
                        <x-icon :name="$link['icon']" />
                        {{ $link['label'] }}
                    </x-button>
                @endforeach
            </div>

            @if ($card['truncated'])
                <p class="mb-3 type-small">Menampilkan 500 gerakan terakhir. Saldo awal sudah memuat gerakan sebelumnya. Persempit dengan tanggal untuk melihat yang lebih lama.</p>
            @endif

            <x-table caption="Kartu stok">
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Dokumen</th>
                        <th scope="col">Jenis</th>
                        @if ($stockStatus === 'all')
                            <th scope="col">Status</th>
                        @endif
                        <th scope="col">Keterangan</th>
                        <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Masuk (kg)') }}</th>
                        <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Keluar (kg)') }}</th>
                        <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Saldo (kg)') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="{{ $stockStatus === 'all' ? 7 : 6 }}" class="text-mill">Saldo awal</td>
                        <td class="num text-right font-semibold">{{ \App\Support\Fmt::weightTotal($card['opening'], 3) }}</td>
                    </tr>
                    @forelse ($card['rows'] as $row)
                        <tr wire:key="card-{{ $loop->index }}">
                            <td>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d-m-Y') }}</td>
                            <td>
                                @if ($row['url'])
                                    <a href="{{ $row['url'] }}" class="text-anodize underline">{{ $row['doc_no'] }}</a>
                                @else
                                    {{ $row['doc_no'] }}
                                @endif
                            </td>
                            <td>
                                {{ $row['type'] }}
                                @if ($row['reversal'])
                                    <span class="type-small text-watch">(pembalik)</span>
                                @endif
                            </td>
                            @if ($stockStatus === 'all')
                                <td @class(['text-critical' => $row['status'] === 'Reject'])>{{ $row['status'] }}</td>
                            @endif
                            <td class="type-small">{{ $row['note'] }}</td>
                            <td class="num text-right">{{ $row['in'] === null ? '' : \App\Support\Fmt::weightRowNumber($row['in'], $perPiece, 3) }}</td>
                            <td class="num text-right">{{ $row['out'] === null ? '' : \App\Support\Fmt::weightRowNumber($row['out'], $perPiece, 3) }}</td>
                            <td @class(['num text-right font-semibold', 'text-critical' => $row['balance'] < 0])>{{ \App\Support\Fmt::weightRowNumber($row['balance'], $perPiece, 3) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $stockStatus === 'all' ? 8 : 7 }}" class="text-mill">Belum ada gerakan pada rentang ini.</td>
                        </tr>
                    @endforelse
                    <tr>
                        <td colspan="{{ $stockStatus === 'all' ? 7 : 6 }}" class="font-semibold">Saldo akhir</td>
                        <td @class(['num text-right font-semibold', 'text-critical' => $card['closing'] < 0])>{{ \App\Support\Fmt::weightTotal($card['closing'], 3) }}</td>
                    </tr>
                </tbody>
            </x-table>

            @if ($stockStatus === 'all')
                <p class="mt-3 type-small">Saldo akhir per status: Good {{ \App\Support\Fmt::weightTotal($card['closingByStatus']['good'], 3) }} · Reject {{ \App\Support\Fmt::weightTotal($card['closingByStatus']['reject'], 3) }}</p>
            @endif
        </x-panel>
    @endif
</div>
