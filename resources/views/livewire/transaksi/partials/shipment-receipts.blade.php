@if ($extra['lines']->isNotEmpty())
    <x-panel title="Penerimaan kiriman">
        <p class="type-body mb-4">Status perjalanan: <span class="font-semibold">{{ $extra['transit'] }}</span></p>

        <x-table caption="Isi kiriman dan penerimaannya">
            <thead>
                <tr>
                    <th scope="col">Bahan</th>
                    <th scope="col">Gudang</th>
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Packing list (kg)') }}</th>
                    <th scope="col" class="text-right">{{ \App\Support\Fmt::weightRowLabel('Diterima (kg)') }}</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($extra['lines'] as $line)
                    @php
                        $received = $line->receivedKg();
                        $perPiece = $line->material->weight_per_piece_kg === null ? null : (float) $line->material->weight_per_piece_kg;
                    @endphp
                    <tr wire:key="shl-{{ $line->id }}">
                        <td>{{ $line->material->display_name }}</td>
                        <td>{{ $line->warehouse->code }}</td>
                        <td class="num text-right">{{ \App\Support\Fmt::weightRowNumber((float) $line->packing_list_kg, $perPiece) }}</td>
                        <td class="num text-right">{{ \App\Support\Fmt::weightRowNumber($received, $perPiece) }}</td>
                        <td>
                            @if ($line->isFullyReceived())
                                <x-status level="ok">Diterima</x-status>
                            @elseif ($received > 0)
                                <x-status level="watch">Sebagian</x-status>
                            @else
                                <x-status level="neutral">Belum diterima</x-status>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>

        @if ($extra['receipts']->isNotEmpty())
            <h3 class="type-body mt-6 mb-2 font-semibold">Dokumen penerimaan</h3>
            <ul class="flex flex-col gap-1">
                @foreach ($extra['receipts'] as $receipt)
                    <li class="type-body">
                        <a href="{{ route('trx.receipts.edit', $receipt->id) }}" class="text-anodize underline">{{ $receipt->doc_no }}</a>
                        · {{ $receipt->warehouse->code }} · {{ $receipt->status->label() }}
                    </li>
                @endforeach
            </ul>
        @endif
    </x-panel>
@endif
