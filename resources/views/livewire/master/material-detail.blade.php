<div>
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="type-small">
                <a href="{{ route('master.index') }}" class="text-anodize underline">Master data</a> /
                <a href="{{ route('master.materials') }}" class="text-anodize underline">Bahan baku</a>
            </p>
            <h1 class="type-page-title">{{ $material->display_name }}</h1>
            <p class="type-small num">{{ $material->code }}</p>
        </div>
        <x-refresh-button />
    </header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-panel>
            <h2 class="type-section-title mb-3">Spesifikasi</h2>
            <dl class="grid grid-cols-[10rem_1fr] gap-y-2 type-body">
                <dt class="text-mill">Bentuk</dt><dd>{{ $material->form->label() }}</dd>
                <dt class="text-mill">Jenis cor</dt><dd>{{ $material->cast_type?->label() ?? 'Belum diketahui' }}</dd>
                <dt class="text-mill">Coating</dt><dd>{{ $material->coating->name }}</dd>
                @if ($material->legacy_codes)
                    <dt class="text-mill">Kode lama gudang</dt><dd class="num">{{ $material->legacy_codes }}</dd>
                @endif
                <dt class="text-mill">Alloy</dt><dd>{{ $material->alloy->code }} · density {{ \App\Support\Fmt::number((float) $material->alloy->density, 2) }} g/cm³</dd>
                <dt class="text-mill">Temper</dt><dd>{{ $material->temper->code }}</dd>
                <dt class="text-mill">Tebal</dt><dd class="num">{{ \App\Support\Fmt::number((float) $material->thickness_mm, 2) }} mm</dd>
                @if ($material->diameter_mm !== null)
                    <dt class="text-mill">Diameter</dt><dd class="num">{{ \App\Support\Fmt::number((float) $material->diameter_mm, 1) }} mm</dd>
                @endif
                @if ($material->width_mm !== null)
                    <dt class="text-mill">Lebar</dt><dd class="num">{{ \App\Support\Fmt::number((float) $material->width_mm, 1) }} mm</dd>
                @endif
                @if ($material->length_mm !== null)
                    <dt class="text-mill">Panjang</dt><dd class="num">{{ \App\Support\Fmt::number((float) $material->length_mm, 1) }} mm</dd>
                @endif
                <dt class="text-mill">Berat per lembar</dt>
                <dd class="num">
                    @if ($material->weight_per_piece_kg !== null)
                        {{ \Illuminate\Support\Number::format((float) $material->weight_per_piece_kg, precision: 4, locale: 'id') }} kg{{ $material->weight_override ? ' (manual)' : '' }}
                    @else
                        Dicatat per kg
                    @endif
                </dd>
                @if ($material->notes)
                    <dt class="text-mill">Catatan</dt><dd>{{ $material->notes }}</dd>
                @endif
                <dt class="text-mill">Status</dt>
                <dd>
                    @if ($material->is_active)
                        <x-status level="ok">Aktif</x-status>
                    @else
                        <x-status level="neutral">Nonaktif</x-status>
                    @endif
                </dd>
            </dl>
            <p class="type-small mt-4">Stok per gudang dan riwayat order tampil di sini setelah modul transaksi dibuat.</p>
        </x-panel>

        <x-panel>
            <h2 class="type-section-title mb-3">Dipakai untuk produk</h2>
            <x-table caption="Produk pemakai bahan ini">
                <thead>
                    <tr>
                        <th scope="col">Produk</th>
                        <th scope="col">Divisi</th>
                        <th scope="col">Komponen</th>
                        <th scope="col" class="text-right">Lembar per unit</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($components as $component)
                        <tr wire:key="component-{{ $component->id }}">
                            <td class="font-semibold"><a href="{{ route('master.products.show', $component->product) }}" class="text-anodize underline">{{ $component->product->name }}</a></td>
                            <td>{{ $component->division->code }}</td>
                            <td>{{ $component->component->label() }}</td>
                            <td class="num text-right">{{ \App\Support\Fmt::number((float) $component->pieces_per_unit, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-mill">Belum dipakai di BOM produk mana pun.</td></tr>
                    @endforelse
                </tbody>
            </x-table>
        </x-panel>
    </div>

    <x-panel class="mt-6">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-4">
            <h2 class="type-section-title">Parameter stok per gudang</h2>
            @can('master.update')
                <x-button wire:click="create"><x-icon name="plus" /> Tambah gudang</x-button>
            @endcan
        </div>

        <x-table caption="Parameter stok per gudang">
            <thead>
                <tr>
                    <th scope="col">Gudang</th>
                    <th scope="col">Kelas pemakaian</th>
                    <th scope="col" class="text-right">Buffer</th>
                    <th scope="col" class="text-right">Kelipatan order</th>
                    <th scope="col">Supplier utama</th>
                    <th scope="col"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($params as $param)
                    <tr wire:key="param-{{ $param->id }}">
                        <td class="font-semibold">{{ $param->warehouse->code }}</td>
                        <td>{{ $param->movement_class->label() }}</td>
                        <td class="num text-right">{{ \App\Support\Fmt::weight((float) $param->buffer_kg) }}</td>
                        <td class="num text-right">{{ $param->order_multiple_kg !== null ? \App\Support\Fmt::weight((float) $param->order_multiple_kg) : '—' }}</td>
                        <td>{{ $param->preferredSupplier?->code ?? '—' }}</td>
                        <td>
                            @can('master.update')
                                <div class="flex flex-nowrap items-center justify-end gap-2">
                                    <x-icon-button icon="pencil" label="Edit {{ $param->warehouse->code }}" wire:click="edit({{ $param->id }})" />
                                    <x-icon-button icon="trash-2" label="Hapus {{ $param->warehouse->code }}" wire:click="remove({{ $param->id }})" confirm="Hapus parameter stok gudang {{ $param->warehouse->code }}?" confirm-title="Hapus parameter stok" confirm-label="Hapus" confirm-danger />
                                </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-mill">Belum ada parameter stok. Tanpa parameter, bahan ini tidak punya buffer.</td></tr>
                @endforelse
            </tbody>
        </x-table>
    </x-panel>

    @if ($showForm && $editingId)
        <x-edit-lock-guard :token="$editLockToken" />
    @endif

    <x-dialog :show="$showForm" :title="$editingId ? 'Edit parameter stok' : 'Tambah parameter stok'">
        <form wire:submit="save" class="flex flex-col gap-4" novalidate>
            <x-required-note />

            <x-select label="Gudang" name="warehouse_id" required wire:model="warehouse_id" :error="$errors->first('warehouse_id')">
                <option value="">Pilih…</option>
                @foreach ($warehouses as $warehouse)
                    <option value="{{ $warehouse->id }}">{{ $warehouse->code }} · {{ $warehouse->name }}</option>
                @endforeach
            </x-select>
            <x-select label="Kelas pemakaian" name="movement_class" required wire:model="movement_class" :error="$errors->first('movement_class')">
                @foreach ($classes as $class)
                    <option value="{{ $class->value }}">{{ $class->label() }}</option>
                @endforeach
            </x-select>
            <x-input :label="\App\Support\Fmt::weightLabel('Buffer (kg)')" name="buffer_kg" required type="number" step="any" wire:model="buffer_kg" :error="$errors->first('buffer_kg')" />
            <x-input :label="\App\Support\Fmt::weightLabel('Kelipatan order (kg)')" name="order_multiple_kg" type="number" step="any" wire:model="order_multiple_kg" hint="Kosong bila tidak ada kelipatan." :error="$errors->first('order_multiple_kg')" />
            <x-select label="Supplier utama" name="preferred_supplier_id" wire:model="preferred_supplier_id" :error="$errors->first('preferred_supplier_id')">
                <option value="">Tidak ada</option>
                @foreach ($suppliers as $supplier)
                    <option value="{{ $supplier->id }}">{{ $supplier->code }}</option>
                @endforeach
            </x-select>

            <div class="flex justify-end gap-2">
                <x-button wire:click="closeDialog">Batal</x-button>
                <x-button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Simpan</x-button>
            </div>
        </form>
    </x-dialog>
</div>
