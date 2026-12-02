<div>
    <header class="mb-6">
        <p class="type-small">
            <a href="{{ route('master.index') }}" class="text-anodize underline">Master data</a> /
            <a href="{{ route('master.products') }}" class="text-anodize underline">Produk</a>
        </p>
        <h1 class="type-page-title">{{ $product->name }}</h1>
        <p class="type-small">
            <span class="num">{{ $product->code }}</span> · {{ $product->category->name }} · {{ $product->division->code }}@if ($product->size_label) · {{ $product->size_label }}@endif
        </p>
    </header>

    <x-panel>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-4">
            <h2 class="type-section-title">Komposisi bahan (BOM)</h2>
            @can('master.update')
                <x-button variant="primary" wire:click="create"><x-icon name="plus" /> Tambah komponen</x-button>
            @endcan
        </div>

        <x-table caption="Komposisi bahan produk">
            <thead>
                <tr>
                    <th scope="col">Komponen</th>
                    <th scope="col">Bahan</th>
                    <th scope="col" class="text-right">Lembar per unit</th>
                    <th scope="col" class="text-right">Susut</th>
                    <th scope="col" class="text-right">Kg per unit</th>
                    <th scope="col"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($components as $row)
                    <tr wire:key="bom-{{ $row->id }}">
                        <td class="font-semibold">{{ $row->component->label() }}</td>
                        <td>
                            <a href="{{ route('master.materials.show', $row->material) }}" class="text-anodize underline">{{ $row->material->display_name }}</a>
                            @unless ($row->material->is_active)
                                <span class="type-small">(nonaktif)</span>
                            @endunless
                        </td>
                        <td class="num text-right">{{ \App\Support\Fmt::number((float) $row->pieces_per_unit, 2) }}</td>
                        <td class="num text-right">{{ $row->scrap_pct !== null ? \App\Support\Fmt::number((float) $row->scrap_pct, 1).'%' : '—' }}</td>
                        <td class="num text-right">{{ $row->kgPerUnit() !== null ? \Illuminate\Support\Number::format($row->kgPerUnit(), precision: 4, locale: 'id').' kg' : '—' }}</td>
                        <td>
                            @can('master.update')
                                <div class="flex justify-end gap-2">
                                    <x-button wire:click="edit({{ $row->id }})" class="h-8 px-3">
                                        <x-icon name="pencil" /> Edit <span class="sr-only">{{ $row->component->label() }}</span>
                                    </x-button>
                                    <x-button wire:click="remove({{ $row->id }})" confirm="Hapus komponen {{ $row->component->label() }} dari produk ini?" confirm-title="Hapus komponen" confirm-label="Hapus" confirm-danger class="h-8 px-3">
                                        <x-icon name="trash-2" /> Hapus <span class="sr-only">{{ $row->component->label() }}</span>
                                    </x-button>
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-mill">Belum ada komponen. Tambahkan bahan yang dipakai produk ini.</td></tr>
                @endforelse
            </tbody>
            @if ($components->isNotEmpty())
                <tfoot>
                    <tr>
                        <th scope="row" colspan="4" class="text-right">Total per unit</th>
                        <td class="num text-right font-semibold">{{ \Illuminate\Support\Number::format($totalKgPerUnit, precision: 4, locale: 'id') }} kg</td>
                        <td></td>
                    </tr>
                </tfoot>
            @endif
        </x-table>

        @if ($hasUnweighed)
            <p class="type-small mt-3">Bahan coil atau sheet dicatat per kg, jadi tidak masuk hitungan kg per unit.</p>
        @endif
    </x-panel>

    <x-dialog :show="$showForm" :title="$editingId ? 'Edit komponen' : 'Tambah komponen'">
        <form wire:submit="save" class="flex flex-col gap-4" novalidate>
            <x-select label="Komponen" name="component" wire:model="component" :error="$errors->first('component')">
                @foreach ($types as $type)
                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                @endforeach
            </x-select>
            <x-select label="Bahan" name="material_id" wire:model="material_id" :error="$errors->first('material_id')">
                <option value="">Pilih…</option>
                @foreach ($materials as $material)
                    <option value="{{ $material->id }}">{{ $material->display_name }}</option>
                @endforeach
            </x-select>
            <x-input label="Lembar per unit" name="pieces_per_unit" type="number" step="0.01" wire:model="pieces_per_unit" :error="$errors->first('pieces_per_unit')" />
            <x-input label="Susut (%)" name="scrap_pct" type="number" step="0.1" wire:model="scrap_pct" hint="Opsional." :error="$errors->first('scrap_pct')" />
            <x-input label="Catatan" name="notes" wire:model="notes" :error="$errors->first('notes')" />

            <div class="flex justify-end gap-2">
                <x-button wire:click="closeDialog">Batal</x-button>
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Simpan</x-button>
            </div>
        </form>
    </x-dialog>
</div>
