<div>
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="type-page-title">{{ $title }}</h1>
        <div class="flex flex-wrap gap-2">
            <x-refresh-button />
            @if ($canCreate)
                <x-button variant="primary" :href="route($prefix.'.create')">
                    <x-icon name="plus" />
                    Buat {{ strtolower($title) }}
                </x-button>
            @endif
        </div>
    </header>

    <x-panel>
        <div class="mb-4 flex flex-wrap items-end gap-4">
            <x-input label="Cari" name="search" type="search" wire:model.live.debounce.300ms="search" class="w-full sm:w-72" autocomplete="off" />
            <x-select label="Status" name="status" wire:model.live="status" class="w-[calc(50%-8px)] sm:w-40">
                <option value="">Semua</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </x-select>
            <x-input label="Bulan" name="month" type="month" wire:model.live="month" class="w-[calc(50%-8px)] sm:w-44" />
            @if ($warehouses->isNotEmpty())
                <x-select label="Gudang" name="warehouse" wire:model.live="warehouse" class="w-full sm:w-40">
                    <option value="">Semua</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}">{{ $warehouse->code }}</option>
                    @endforeach
                </x-select>
            @endif
            <p class="type-small ml-auto">{{ $documents->total() }} dokumen</p>
        </div>

        <x-table :caption="'Daftar '.strtolower($title).', bisa diurutkan lewat header kolom'">
            <thead>
                <tr>
                    @include('livewire.transaksi.partials.sortable-header', ['key' => 'doc_no', 'label' => 'Nomor'])
                    @include('livewire.transaksi.partials.sortable-header', ['key' => 'doc_date', 'label' => 'Tanggal'])
                    @include('livewire.transaksi.partials.sortable-header', ['key' => 'created_at', 'label' => 'Diinput'])
                    @foreach ($columns as $column)
                        @if (isset($column['sortKey']))
                            @include('livewire.transaksi.partials.sortable-header', ['key' => $column['sortKey'], 'label' => $column['label'], 'numeric' => $column['numeric'] ?? false])
                        @else
                            <th scope="col" @class(['text-right' => $column['numeric'] ?? false])>{{ $column['label'] }}</th>
                        @endif
                    @endforeach
                    @include('livewire.transaksi.partials.sortable-header', ['key' => 'status', 'label' => 'Status'])
                </tr>
            </thead>
            <tbody>
                @forelse ($documents as $document)
                    <tr wire:key="doc-{{ $document->getKey() }}">
                        <td class="font-semibold whitespace-nowrap">
                            <a href="{{ route($prefix.'.edit', $document->getKey()) }}" class="text-anodize underline">{{ $document->doc_no }}</a>
                            @if ($editLocks->has($document->getKey()))
                                <span class="block type-small text-watch">Sedang dibuka oleh {{ $editLocks[$document->getKey()]->user->name }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">{{ $document->doc_date->format('d-m-Y') }}</td>
                        <td class="whitespace-nowrap">{{ $document->created_at?->format('d-m-Y H:i') ?? '—' }}</td>
                        @foreach ($columns as $column)
                            <td @class(['num text-right' => $column['numeric'] ?? false])>{{ $column['value']($document) ?? '—' }}</td>
                        @endforeach
                        <td><x-status :level="$document->status->level()">{{ $document->status->label() }}</x-status></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($columns) + 4 }}" class="text-mill">Belum ada dokumen yang cocok.</td>
                    </tr>
                @endforelse
            </tbody>
        </x-table>

        <div class="mt-4">{{ $documents->links() }}</div>
    </x-panel>
</div>
