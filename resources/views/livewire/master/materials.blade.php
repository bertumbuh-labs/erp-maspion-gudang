<div>
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="type-small"><a href="{{ route('master.index') }}" class="text-anodize underline">Master data</a></p>
            <h1 class="type-page-title">Bahan baku</h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-refresh-button />
            <x-button wire:click="export">
                <x-icon name="download" />
                Ekspor CSV
            </x-button>
            @can('master.create')
                <x-button variant="primary" wire:click="create">
                    <x-icon name="plus" />
                    Tambah bahan
                </x-button>
            @endcan
        </div>
    </header>

    <x-panel>
        <div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-input label="Cari" name="search" type="search" wire:model.live.debounce.300ms="search" autocomplete="off" class="sm:col-span-2" />
            <x-select label="Status" name="status" wire:model.live="status">
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
                <option value="all">Semua</option>
            </x-select>
            <x-select label="Bentuk" name="formFilter" wire:model.live="formFilter">
                <option value="">Semua</option>
                @foreach ($forms as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-select label="Alloy" name="alloyFilter" wire:model.live="alloyFilter">
                <option value="">Semua</option>
                @foreach ($alloys as $alloy)
                    <option value="{{ $alloy->id }}">{{ $alloy->code }}</option>
                @endforeach
            </x-select>
            <x-select label="Temper" name="temperFilter" wire:model.live="temperFilter">
                <option value="">Semua</option>
                @foreach ($tempers as $temper)
                    <option value="{{ $temper->id }}">{{ $temper->code }}</option>
                @endforeach
            </x-select>
            <x-select label="Coating" name="coatingFilter" wire:model.live="coatingFilter">
                <option value="">Semua</option>
                @foreach ($coatings as $coating)
                    <option value="{{ $coating->id }}">{{ $coating->name }}</option>
                @endforeach
            </x-select>
            <x-input label="Tebal (mm)" name="thicknessFilter" type="number" step="0.01" wire:model.live.debounce.400ms="thicknessFilter" />
            <x-select label="Gudang" name="warehouseFilter" wire:model.live="warehouseFilter">
                <option value="">Semua</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}">{{ $warehouse->code }}</option>
                @endforeach
            </x-select>
            <x-select label="Kelas pemakaian" name="classFilter" wire:model.live="classFilter">
                <option value="">Semua</option>
                @foreach ($classes as $class)
                    <option value="{{ $class->value }}">{{ $class->label() }}</option>
                @endforeach
            </x-select>
        </div>

        <p class="type-small mb-2">{{ $materials->count() }} bahan</p>

        <x-table caption="Daftar bahan baku">
            <thead>
                <tr>
                    <th scope="col">Bahan</th>
                    <th scope="col">Kode</th>
                    <th scope="col">Bentuk</th>
                    <th scope="col" class="text-right">Berat per lembar</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($materials as $material)
                    <tr wire:key="material-{{ $material->id }}">
                        <td class="font-semibold">
                            {{ $material->display_name }}
                            @if ($material->legacy_codes)
                                <span class="type-small block font-normal num">{{ $material->legacy_codes }}</span>
                            @endif
                        </td>
                        <td class="num">{{ $material->code }}</td>
                        <td>{{ $material->form->label() }}</td>
                        <td class="num text-right">
                            @if ($material->weight_per_piece_kg !== null)
                                {{ \Illuminate\Support\Number::format((float) $material->weight_per_piece_kg, precision: 4, locale: 'id') }} kg{{ $material->weight_override ? ' (manual)' : '' }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if ($material->is_active)
                                <x-status level="ok">Aktif</x-status>
                            @else
                                <x-status level="neutral">Nonaktif</x-status>
                            @endif
                        </td>
                        <td>
                            <div class="flex flex-nowrap items-center justify-end gap-2">
                                <a href="{{ route('master.materials.show', $material) }}" class="inline-flex h-8 items-center whitespace-nowrap rounded-control border border-rule bg-sheet px-3 type-body font-semibold">
                                    Detail
                                    <span class="sr-only">{{ $material->code }}</span>
                                </a>
                                @can('master.update')
                                    <x-icon-button icon="pencil" label="Edit {{ $material->code }}" wire:click="edit({{ $material->id }})" />
                                    <x-icon-button :icon="$material->is_active ? 'eye-off' : 'eye'" label="{{ $material->is_active ? 'Nonaktifkan' : 'Aktifkan' }} {{ $material->code }}" wire:click="toggleActive({{ $material->id }})" />
                                @endcan
                                @can('master.delete')
                                    <x-icon-button icon="trash-2" label="Hapus {{ $material->code }}" wire:click="delete({{ $material->id }})" confirm="Hapus {{ $material->display_name }}? Bahan yang sudah dipakai tidak bisa dihapus, hanya dinonaktifkan." confirm-title="Hapus bahan" confirm-label="Hapus" confirm-danger />
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-mill">Tidak ada bahan yang cocok.</td>
                    </tr>
                @endforelse
            </tbody>
        </x-table>
    </x-panel>

    @if ($showForm && $editingId)
        <x-edit-lock-guard :token="$editLockToken" />
    @endif

    <x-dialog :show="$showForm" :title="$editingId ? 'Edit bahan' : 'Tambah bahan'" size="max-w-xl">
        <form wire:submit="save" class="flex flex-col gap-4" novalidate>
            <x-required-note />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-select label="Bentuk" name="form" required wire:model.live="form" :error="$errors->first('form')">
                    @foreach ($forms as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>
                <x-select label="Jenis cor" name="cast_type" :required="$castTypeRequired" wire:model.live="cast_type" :error="$errors->first('cast_type')">
                    <option value="">{{ $castTypeRequired ? 'Pilih…' : 'Belum diketahui' }}</option>
                    @foreach ($casts as $cast)
                        <option value="{{ $cast->value }}">{{ $cast->label() }}</option>
                    @endforeach
                </x-select>
                <x-select label="Coating" name="coating_id" required wire:model.live="coating_id" :error="$errors->first('coating_id')">
                    @foreach ($coatings as $coating)
                        <option value="{{ $coating->id }}">{{ $coating->name }}</option>
                    @endforeach
                </x-select>
                <x-select label="Alloy" name="alloy_id" required wire:model.live="alloy_id" :error="$errors->first('alloy_id')">
                    <option value="">Pilih…</option>
                    @foreach ($alloys as $alloy)
                        <option value="{{ $alloy->id }}">{{ $alloy->code }}</option>
                    @endforeach
                </x-select>
                <x-select label="Temper" name="temper_id" required wire:model.live="temper_id" :error="$errors->first('temper_id')">
                    <option value="">Pilih…</option>
                    @foreach ($tempers as $temper)
                        <option value="{{ $temper->id }}">{{ $temper->code }}</option>
                    @endforeach
                </x-select>
                <x-input label="Tebal (mm)" name="thickness_mm" required type="number" step="0.01" wire:model.live.debounce.400ms="thickness_mm" :error="$errors->first('thickness_mm')" />

                @if ($formType->usesDiameter())
                    <x-input label="Diameter (mm)" name="diameter_mm" required type="number" step="0.1" wire:model.live.debounce.400ms="diameter_mm" :error="$errors->first('diameter_mm')" />
                @endif
                @if ($formType->usesWidth())
                    <x-input :label="$formType->usesLength() ? 'Lebar (mm)' : 'Lebar strip (mm)'" name="width_mm" required type="number" step="0.1" wire:model.live.debounce.400ms="width_mm" :error="$errors->first('width_mm')" />
                @endif
                @if ($formType->usesLength())
                    <x-input label="Panjang (mm)" name="length_mm" required type="number" step="0.1" wire:model.live.debounce.400ms="length_mm" :error="$errors->first('length_mm')" />
                @endif
            </div>

            <x-input label="Kode lama gudang (opsional)" name="legacy_codes" wire:model="legacy_codes" :error="$errors->first('legacy_codes')" autocomplete="off" />

            <div class="rounded-control border border-rule bg-ingot p-3" aria-live="polite">
                <p class="type-small">Dibuat otomatis</p>
                @if ($this->preview)
                    <p class="type-body font-semibold">{{ $this->preview['name'] }}</p>
                    <p class="type-small num">{{ $this->preview['code'] }}</p>
                    <p class="type-body mt-1">
                        Berat per lembar:
                        @if ($weight_override)
                            diisi manual
                        @elseif ($this->preview['weight'] !== null)
                            <span class="num font-semibold">{{ \Illuminate\Support\Number::format($this->preview['weight'], precision: 4, locale: 'id') }} kg</span>
                        @else
                            tidak dihitung (dicatat per kg)
                        @endif
                    </p>
                @else
                    <p class="type-body text-mill">Lengkapi bentuk, alloy, temper, dan ukuran.</p>
                @endif
            </div>

            @error('duplicate')
                <p class="flex items-start gap-1 type-body text-critical!" role="alert">
                    <x-icon name="circle-alert" class="mt-0.5 shrink-0" />
                    <span>{{ $message }}</span>
                </p>
            @enderror

            @if ($formType->hasWeightFormula())
                <div>
                    <label class="flex items-center gap-2 type-body">
                        <input type="checkbox" wire:model.live="weight_override" class="size-4">
                        Isi berat dari timbangan (tanpa rumus)
                    </label>
                    @if ($weight_override)
                        <x-input label="Berat per lembar (kg)" name="weight_per_piece_kg" required type="number" step="0.0001" wire:model="weight_per_piece_kg" :error="$errors->first('weight_per_piece_kg')" class="mt-2" />
                    @endif
                </div>
            @endif

            <div class="flex justify-end gap-2">
                <x-button wire:click="closeDialog">Batal</x-button>
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Simpan bahan</x-button>
            </div>
        </form>
    </x-dialog>
</div>
