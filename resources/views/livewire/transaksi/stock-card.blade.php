<div>
    <header class="mb-6">
        <h1 class="type-page-title">Kartu stok</h1>
        <p class="type-small mt-1">Riwayat gerakan satu bahan di satu gudang, dengan saldo berjalan. Jurnal pembalik ditandai.</p>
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
        <x-panel :title="$selectedMaterial?->display_name">
            @if ($card['truncated'])
                <p class="mb-3 type-small">Menampilkan 500 gerakan terakhir. Saldo awal sudah memuat gerakan sebelumnya. Persempit dengan tanggal untuk melihat yang lebih lama.</p>
            @endif

            <x-table caption="Kartu stok">
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Dokumen</th>
                        <th scope="col">Jenis</th>
                        <th scope="col" class="text-right">Masuk (kg)</th>
                        <th scope="col" class="text-right">Keluar (kg)</th>
                        <th scope="col" class="text-right">Saldo (kg)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="5" class="text-mill">Saldo awal</td>
                        <td class="num text-right font-semibold">{{ number_format($card['opening'], 3, ',', '.') }}</td>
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
                            <td class="num text-right">{{ $row['in'] === null ? '' : number_format($row['in'], 3, ',', '.') }}</td>
                            <td class="num text-right">{{ $row['out'] === null ? '' : number_format($row['out'], 3, ',', '.') }}</td>
                            <td @class(['num text-right font-semibold', 'text-critical' => $row['balance'] < 0])>{{ number_format($row['balance'], 3, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-mill">Belum ada gerakan pada rentang ini.</td>
                        </tr>
                    @endforelse
                    <tr>
                        <td colspan="5" class="font-semibold">Saldo akhir</td>
                        <td @class(['num text-right font-semibold', 'text-critical' => $card['closing'] < 0])>{{ number_format($card['closing'], 3, ',', '.') }}</td>
                    </tr>
                </tbody>
            </x-table>
        </x-panel>
    @endif
</div>
