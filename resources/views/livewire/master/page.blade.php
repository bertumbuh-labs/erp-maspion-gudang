<div>
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="type-small"><a href="{{ route('master.index') }}" class="text-anodize underline">Master data</a></p>
            <h1 class="type-page-title">{{ $title }}</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-button wire:click="export">
                <x-icon name="download" />
                Ekspor CSV
            </x-button>
            @can('master.create')
                <x-button variant="primary" wire:click="create">
                    <x-icon name="plus" />
                    Tambah {{ $singular }}
                </x-button>
            @endcan
        </div>
    </header>

    <x-panel>
        <div class="mb-4 flex flex-wrap items-end gap-4">
            <x-input label="Cari" name="search" type="search" wire:model.live.debounce.300ms="search" class="w-full sm:w-72" autocomplete="off" />
            <x-select label="Status" name="status" wire:model.live="status" class="w-full sm:w-48">
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
                <option value="all">Semua</option>
            </x-select>
            <p class="type-small ml-auto">{{ $rows->count() }} data</p>
        </div>

        <x-table :caption="'Daftar '.$singular">
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <th scope="col" @class(['text-right' => $column['numeric'] ?? false])>{{ $column['label'] }}</th>
                    @endforeach
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr wire:key="row-{{ $row->getKey() }}">
                        @foreach ($columns as $column)
                            <td @class(['num text-right' => $column['numeric'] ?? false, 'font-semibold' => $loop->first])>{{ $column['value']($row) ?? '—' }}</td>
                        @endforeach
                        <td>
                            @if ($row->is_active)
                                <x-status level="ok">Aktif</x-status>
                            @else
                                <x-status level="neutral">Nonaktif</x-status>
                            @endif
                        </td>
                        <td>
                            <div class="flex flex-wrap justify-end gap-2">
                                @if ($rowActionsView)
                                    @include($rowActionsView, ['row' => $row])
                                @endif
                                @can('master.update')
                                    <x-button wire:click="edit({{ $row->getKey() }})" class="h-8 px-3">
                                        <x-icon name="pencil" />
                                        Edit
                                        <span class="sr-only">{{ $row->code ?? $row->getKey() }}</span>
                                    </x-button>
                                    <x-button wire:click="toggleActive({{ $row->getKey() }})" class="h-8 px-3">
                                        {{ $row->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        <span class="sr-only">{{ $row->code ?? $row->getKey() }}</span>
                                    </x-button>
                                @endcan
                                @can('master.delete')
                                    <x-button wire:click="delete({{ $row->getKey() }})" confirm="Hapus {{ $row->code ?? $row->name }}? Data yang sudah dipakai tidak bisa dihapus, hanya dinonaktifkan." confirm-title="Hapus {{ $singular }}" confirm-label="Hapus" confirm-danger class="h-8 px-3">
                                        <x-icon name="trash-2" />
                                        Hapus
                                        <span class="sr-only">{{ $row->code ?? $row->getKey() }}</span>
                                    </x-button>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($columns) + 2 }}" class="text-mill">Tidak ada data yang cocok.</td>
                    </tr>
                @endforelse
            </tbody>
        </x-table>
    </x-panel>

    <x-dialog :show="$showForm" :title="($editingId ? 'Edit ' : 'Tambah ').$singular">
        <form wire:submit="save" class="flex flex-col gap-4" novalidate>
            @foreach ($fields as $field)
                @php
                    $type = $field['type'] ?? 'text';
                    $error = $errors->first('form.'.$field['name']);
                @endphp

                @if ($type === 'select')
                    <x-select :label="$field['label']" :name="'form_'.$field['name']" wire:model="form.{{ $field['name'] }}" :error="$error">
                        <option value="">{{ $field['placeholder'] ?? 'Pilih…' }}</option>
                        @foreach ($field['options'] as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-select>
                @elseif ($type === 'textarea')
                    <div>
                        <label for="f-form-{{ $field['name'] }}" class="mb-1 block type-body font-semibold">{{ $field['label'] }}</label>
                        <textarea id="f-form-{{ $field['name'] }}" rows="3" wire:model="form.{{ $field['name'] }}" class="w-full rounded-control border border-rule bg-sheet px-3 py-2 type-body text-graphite"></textarea>
                    </div>
                @else
                    <x-input
                        :label="$field['label']"
                        :name="'form_'.$field['name']"
                        :type="$type === 'number' ? 'number' : 'text'"
                        wire:model="form.{{ $field['name'] }}"
                        :step="$field['step'] ?? null"
                        :hint="$field['hint'] ?? null"
                        :error="$error"
                        autocomplete="off"
                        :autofocus="$loop->first"
                    />
                @endif
            @endforeach

            <div class="flex justify-end gap-2">
                <x-button wire:click="closeDialog">Batal</x-button>
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Simpan</x-button>
            </div>
        </form>
    </x-dialog>
</div>
