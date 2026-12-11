@if ($extra['balances']->isNotEmpty())
    @php
        $fulfillment = ['open' => ['neutral', 'Belum diterima'], 'partial' => ['watch', 'Sebagian'], 'received' => ['ok', 'Selesai'], 'closed_short' => ['neutral', 'Ditutup']];
    @endphp

    <x-panel title="Sisa order per baris">
        <x-table caption="Sisa order per baris PO">
            <thead>
                <tr>
                    <th scope="col">Baris</th>
                    <th scope="col">Divisi</th>
                    <th scope="col">Bahan</th>
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Dipesan (kg)') }}</th>
                    @if ($extra['showPreGoLive'])
                        <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Sebelum go-live (kg)') }}</th>
                    @endif
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Diterima (kg)') }}</th>
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Ditutup (kg)') }}</th>
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Sisa (kg)') }}</th>
                    <th scope="col">Status</th>
                    @if ($extra['canClose'])
                        <th scope="col"><span class="sr-only">Aksi</span></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($extra['balances'] as $row)
                    @php
                        [$level, $label] = $fulfillment[$row->fulfillment_status] ?? ['neutral', $row->fulfillment_status];
                        $perPiece = $extra['perPiece'][$row->material_id] ?? null;
                    @endphp
                    <tr wire:key="bal-{{ $row->po_line_id }}">
                        <td class="num">{{ $row->line_no }}</td>
                        <td>{{ $row->division_code }}</td>
                        <td>{{ $row->material_name }}</td>
                        <td class="num text-right">{{ \App\Support\Fmt::weightRowNumber((float) $row->ordered_kg, $perPiece) }}</td>
                        @if ($extra['showPreGoLive'])
                            <td class="num text-right">{{ \App\Support\Fmt::weightRowNumber((float) $row->received_before_golive_kg, $perPiece) }}</td>
                        @endif
                        <td class="num text-right">{{ \App\Support\Fmt::weightRowNumber((float) $row->received_kg, $perPiece) }}</td>
                        <td class="num text-right">{{ \App\Support\Fmt::weightRowNumber((float) $row->closed_short_kg, $perPiece) }}</td>
                        <td class="num text-right font-semibold">{{ \App\Support\Fmt::weightRowNumber(max((float) $row->open_kg, 0), $perPiece) }}</td>
                        <td><x-status :level="$level">{{ $label }}</x-status></td>
                        @if ($extra['canClose'])
                            <td>
                                @if ((float) $row->open_kg > 0 || (float) $row->closed_short_kg > 0)
                                    <x-button wire:click="openClose({{ $row->po_line_id }})" class="h-8 px-3">
                                        {{ (float) $row->closed_short_kg > 0 ? 'Ubah penutupan' : 'Tutup sisa' }}
                                        <span class="sr-only">baris {{ $row->line_no }}</span>
                                    </x-button>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    </x-panel>

    <x-dialog :show="$closingLineId !== null" title="Tutup sisa order">
        <form wire:submit="saveClose" class="flex flex-col gap-4" novalidate>
            <p class="type-body">Isi jumlah sisa yang pasti tidak dikirim supplier. Isi 0 untuk membuka kembali.</p>
            <x-input :label="\App\Support\Fmt::weightLabel('Jumlah yang ditutup (kg)')" name="closeKg" required type="number" step="any" wire:model="closeKg" :error="$errors->first('closeKg')" autofocus />
            <x-input label="Alasan" name="closeReason" wire:model="closeReason" :error="$errors->first('closeReason')" maxlength="160" autocomplete="off" />
            <div class="flex justify-end gap-2">
                <x-button wire:click="closeDialog">Batal</x-button>
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveClose">Simpan</x-button>
            </div>
        </form>
    </x-dialog>
@endif
