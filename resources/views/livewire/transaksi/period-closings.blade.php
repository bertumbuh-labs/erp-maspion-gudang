<div>
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="type-page-title">Kunci periode</h1>
            <p class="type-small mt-1">Periode yang terkunci menolak pembuatan, perubahan, dan pembatalan penerimaan, pemakaian, transfer, dan opname. PO dan kiriman tidak terpengaruh.</p>
        </div>
        <x-refresh-button />
    </header>

    <x-panel>
        <x-table caption="Status kunci periode per gudang">
            <thead>
                <tr>
                    <th scope="col">Periode</th>
                    @foreach ($warehouses as $warehouse)
                        <th scope="col">{{ $warehouse->code }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($months as $month)
                    <tr wire:key="period-{{ $month }}">
                        <td class="font-semibold">{{ $month }}</td>
                        @foreach ($warehouses as $warehouse)
                            @php $closing = $locked->get($warehouse->id.':'.$month); @endphp
                            <td wire:key="period-{{ $month }}-{{ $warehouse->id }}">
                                @if ($closing)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-status level="ok">Terkunci</x-status>
                                        <span class="type-small">{{ $closing->closed_at->format('d-m-Y') }}{{ $closing->closer ? ', '.$closing->closer->name : '' }}</span>
                                        @if ($canReopen)
                                            <x-button wire:click="openReopen({{ $warehouse->id }}, '{{ $month }}')" class="h-8 px-3">
                                                Buka
                                                <span class="sr-only">{{ $month }} {{ $warehouse->code }}</span>
                                            </x-button>
                                        @endif
                                    </div>
                                @else
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-status level="neutral">Terbuka</x-status>
                                        <x-button
                                            wire:click="lock({{ $warehouse->id }}, '{{ $month }}')"
                                            confirm="Setelah dikunci, dokumen stok {{ $warehouse->code }} pada {{ $month }} tidak bisa dibuat, diubah, atau dibatalkan. Pastikan opname sudah final."
                                            confirm-title="Kunci {{ $month }} {{ $warehouse->code }}"
                                            confirm-label="Kunci"
                                            class="h-8 px-3"
                                        >
                                            Kunci
                                            <span class="sr-only">{{ $month }} {{ $warehouse->code }}</span>
                                        </x-button>
                                    </div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    </x-panel>

    <x-dialog :show="$showReopen" title="Buka kembali periode">
        <form wire:submit="reopen" class="flex flex-col gap-4" novalidate>
            <p class="type-body">Periode {{ $reopenPeriod }} dibuka kembali. Pembukaan dan alasannya tercatat di log audit.</p>
            <x-input label="Alasan membuka" name="reopenReason" required wire:model="reopenReason" :error="$errors->first('reopenReason')" maxlength="160" autocomplete="off" autofocus />
            <div class="flex justify-end gap-2">
                <x-button wire:click="closeDialog">Batal</x-button>
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="reopen">Buka kembali</x-button>
            </div>
        </form>
    </x-dialog>
</div>
