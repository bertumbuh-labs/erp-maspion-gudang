@use('App\Support\Fmt')

<div>
    <x-panel :title="'Perlu tindakan'.($total > 0 ? ' ('.$total.')' : '')">
        @if ($total === 0)
            <p class="type-body text-mill">Tidak ada ukuran yang perlu ditindaklanjuti hari ini.</p>
        @else
            <x-table caption="Ukuran yang perlu tindakan">
                <thead>
                    <tr>
                        <th scope="col">Ukuran</th>
                        <th scope="col">Gudang</th>
                        <th scope="col">Masalah</th>
                        <th scope="col" class="num">Stok</th>
                        <th scope="col" class="num">Cukup untuk</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($items as $item)
                        <tr wire:key="action-{{ $loop->index }}">
                            <td class="whitespace-nowrap">{{ $item['size'] }}</td>
                            <td>{{ $item['warehouse'] }}</td>
                            <td class="whitespace-nowrap">
                                <x-status :level="$item['level']" class="font-normal!">{{ $item['issue'] }}</x-status>
                            </td>
                            <td @class(['num whitespace-nowrap', 'text-critical' => $item['stock_t'] < 0])>{{ Fmt::tons($item['stock_t']) }}</td>
                            <td class="num whitespace-nowrap">{{ Fmt::number($item['days'], 0) }} hari</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>

            @if ($total > count($items))
                <p class="mt-3 type-small">Menampilkan {{ count($items) }} dari {{ $total }} ukuran.</p>
            @endif
        @endif
    </x-panel>
</div>
