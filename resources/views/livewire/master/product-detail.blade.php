<div>
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="type-small">
                <a href="{{ route('master.index') }}" class="text-anodize underline">Master data</a> /
                <a href="{{ route('master.products') }}" class="text-anodize underline">Produk</a>
            </p>
            <h1 class="type-page-title">{{ $product->name }}</h1>
            <p class="type-small">
                <span class="num">{{ $product->code }}</span> · {{ $product->category->name }} · {{ $divisions->pluck('code')->implode(', ') ?: 'belum ada divisi' }}@if ($product->size_label) · {{ $product->size_label }}@endif · Nama {{ strtolower($product->name_status->label()) }}
            </p>
        </div>
        <x-refresh-button />
    </header>

    <x-panel>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-4">
            <h2 class="type-section-title">Komposisi bahan (BOM) per divisi</h2>
            @can('master.update')
                @if ($currentDivision)
                    <x-button variant="primary" wire:click="create"><x-icon name="plus" /> Tambah komponen</x-button>
                @endif
            @endcan
        </div>

        <div class="mb-4 flex flex-wrap items-end gap-2" role="tablist" aria-label="Divisi pembuat produk">
            @foreach ($divisions as $division)
                <button
                    type="button"
                    role="tab"
                    wire:key="tab-{{ $division->id }}"
                    wire:click="selectDivision({{ $division->id }})"
                    aria-selected="{{ $currentDivision?->id === $division->id ? 'true' : 'false' }}"
                    @class([
                        'h-9 rounded-control border px-4 type-body font-semibold',
                        'border-anodize bg-anodize text-on-anodize' => $currentDivision?->id === $division->id,
                        'border-rule bg-sheet text-graphite' => $currentDivision?->id !== $division->id,
                    ])
                >{{ $division->code }}</button>
            @endforeach

            @can('master.update')
                @if ($addableDivisions->isNotEmpty())
                    <x-select label="Tambah divisi" name="add_division" hide-label class="w-44" x-on:change="if ($event.target.value) { $wire.addDivision(parseInt($event.target.value)); $event.target.value = '' }">
                        <option value="">+ Tambah divisi…</option>
                        @foreach ($addableDivisions as $division)
                            <option value="{{ $division->id }}">{{ $division->code }}</option>
                        @endforeach
                    </x-select>
                @endif
            @endcan
        </div>

        @if ($currentDivision === null)
            <p class="text-mill mb-3">Produk ini belum punya divisi pembuat. Tambahkan divisi, lalu isi BOM-nya.</p>
        @endif

        @can('master.update')
            @if ($currentDivision && $components->isEmpty() && $copySources->isNotEmpty())
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <span class="type-small">BOM {{ $currentDivision->code }} masih kosong. Salin BOM dari divisi lain:</span>
                    @foreach ($copySources as $source)
                        <x-button wire:click="copyBom({{ $source->id }})" class="h-8 px-3">Salin BOM dari {{ $source->code }}</x-button>
                    @endforeach
                </div>
            @endif
        @endcan

        <x-table :caption="'Komposisi bahan produk divisi '.($currentDivision?->code ?? '-')">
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
                                <div class="flex flex-nowrap items-center justify-end gap-2">
                                    <x-icon-button icon="pencil" label="Edit {{ $row->component->label() }}" wire:click="edit({{ $row->id }})" />
                                    <x-icon-button icon="trash-2" label="Hapus {{ $row->component->label() }}" wire:click="remove({{ $row->id }})" confirm="Hapus komponen {{ $row->component->label() }} dari produk ini?" confirm-title="Hapus komponen" confirm-label="Hapus" confirm-danger />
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

    <x-panel class="mt-6">
        <h2 class="type-section-title mb-3">Nama lama dan kode barang jadi</h2>
        <x-table caption="Alias produk">
            <thead>
                <tr>
                    <th scope="col">Nama lama</th>
                    <th scope="col">Divisi</th>
                    <th scope="col">Sumber</th>
                    <th scope="col">Kode barang jadi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($product->aliases->sortBy(['division.code', 'alias']) as $alias)
                    <tr wire:key="alias-{{ $alias->id }}">
                        <td class="font-semibold">{{ $alias->alias }}</td>
                        <td>{{ $alias->division?->code ?? 'Semua' }}</td>
                        <td>{{ $alias->alias_type === 'nama_hutang_produksi' ? 'Hutang produksi' : 'Daftar bahan gudang' }}</td>
                        <td class="num">{{ $alias->sales_code ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-mill">Belum ada nama lama.</td></tr>
                @endforelse
            </tbody>
        </x-table>
    </x-panel>

    @if ($showForm && $editingId)
        <x-edit-lock-guard :token="$editLockToken" />
    @endif

    <x-dialog :show="$showForm" :title="$editingId ? 'Edit komponen' : 'Tambah komponen'">
        <form wire:submit="save" class="flex flex-col gap-4" novalidate>
            <x-required-note />

            <x-select label="Komponen" name="component" required wire:model="component" :error="$errors->first('component')">
                @foreach ($types as $type)
                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                @endforeach
            </x-select>
            <x-select label="Bahan" name="material_id" required wire:model="material_id" :error="$errors->first('material_id')">
                <option value="">Pilih…</option>
                @foreach ($materials as $material)
                    <option value="{{ $material->id }}">{{ $material->display_name }}</option>
                @endforeach
            </x-select>
            <x-input label="Lembar per unit" name="pieces_per_unit" required type="number" step="0.01" wire:model="pieces_per_unit" :error="$errors->first('pieces_per_unit')" />
            <x-input label="Susut (%)" name="scrap_pct" type="number" step="0.1" wire:model="scrap_pct" hint="Opsional." :error="$errors->first('scrap_pct')" />
            <x-input label="Catatan" name="notes" wire:model="notes" :error="$errors->first('notes')" />

            <div class="flex justify-end gap-2">
                <x-button wire:click="closeDialog">Batal</x-button>
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Simpan</x-button>
            </div>
        </form>
    </x-dialog>
</div>
