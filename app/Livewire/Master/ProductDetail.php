<?php

namespace App\Livewire\Master;

use App\Enums\ProductComponentType;
use App\Livewire\Concerns\HoldsEditLock;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductComponent;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class ProductDetail extends Component
{
    use HoldsEditLock;

    #[Locked]
    public int $productId;

    /** Divisi yang BOM-nya sedang ditampilkan. */
    #[Url(as: 'divisi')]
    public ?int $divisionId = null;

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $component = 'body';

    public ?int $material_id = null;

    public string $pieces_per_unit = '1';

    public string $scrap_pct = '';

    public string $notes = '';

    public function mount(Product $product): void
    {
        abort_unless(auth()->user()?->can('master.view'), 403);

        $this->productId = $product->id;
    }

    public function create(): void
    {
        $this->authorizeUpdate();

        $division = $this->currentDivision();

        if ($division === null) {
            $this->dispatch('toast', message: 'Tambahkan divisi pembuat produk dulu.', kind: 'error');

            return;
        }

        $this->divisionId = $division->id;
        $this->resetForm();
        $this->showForm = true;
    }

    public function selectDivision(int $id): void
    {
        $this->divisionId = Product::findOrFail($this->productId)->divisions()->whereKey($id)->firstOrFail()->id;
    }

    public function addDivision(int $id): void
    {
        $this->authorizeUpdate();

        $division = Division::active()->findOrFail($id);

        $product = Product::findOrFail($this->productId);

        if ($product->divisions()->syncWithoutDetaching([$division->id])['attached'] !== []) {
            AuditLog::record('update', $product, null, ['divisi_ditambahkan' => $division->code]);
        }

        $this->divisionId = $division->id;
        $this->dispatch('toast', message: "Divisi {$division->code} ditambahkan. Isi BOM-nya di bawah.");
    }

    /**
     * Salin BOM divisi lain ke divisi yang sedang dibuka, hanya bila BOM-nya masih kosong.
     */
    public function copyBom(int $sourceDivisionId): void
    {
        $this->authorizeUpdate();

        $target = $this->currentDivision();

        abort_if($target === null || $target->id === $sourceDivisionId, 422);

        if (ProductComponent::where('product_id', $this->productId)->where('division_id', $target->id)->exists()) {
            $this->dispatch('toast', message: 'BOM divisi ini sudah ada isinya. Hapus dulu bila ingin menyalin ulang.', kind: 'error');

            return;
        }

        $sources = ProductComponent::where('product_id', $this->productId)->where('division_id', $sourceDivisionId)->get();

        foreach ($sources as $source) {
            ProductComponent::create([
                ...$source->only(['product_id', 'component', 'material_id', 'pieces_per_unit', 'scrap_pct', 'notes']),
                'division_id' => $target->id,
            ]);
        }

        $this->dispatch('toast', message: "{$sources->count()} komponen disalin ke {$target->code}.");
    }

    public function edit(int $id): void
    {
        $this->authorizeUpdate();

        $component = ProductComponent::where('product_id', $this->productId)->findOrFail($id);

        $this->releaseEditLock();

        if (! $this->startEditing($component)) {
            return;
        }

        $this->divisionId = $component->division_id;
        $this->resetForm();
        $this->editingId = $component->id;
        $this->component = $component->component->value;
        $this->material_id = $component->material_id;
        $this->pieces_per_unit = (string) $component->pieces_per_unit;
        $this->scrap_pct = $component->scrap_pct === null ? '' : (string) $component->scrap_pct;
        $this->notes = (string) $component->notes;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorizeUpdate();

        if ($this->editingId && ! $this->holdsEditLockOrClose()) {
            return;
        }

        $validated = $this->validate([
            'component' => ['required', Rule::enum(ProductComponentType::class)],
            'material_id' => [
                'required', Rule::exists('md_materials', 'id')->whereNull('deleted_at'),
                Rule::unique('md_product_components', 'material_id')
                    ->where('product_id', $this->productId)
                    ->where('division_id', $this->divisionId)
                    ->where('component', $this->component)
                    ->ignore($this->editingId),
            ],
            'pieces_per_unit' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'scrap_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'material_id.unique' => 'Komponen ini sudah memakai bahan tersebut. Edit baris yang lama.',
        ], [
            'material_id' => 'bahan', 'pieces_per_unit' => 'lembar per unit', 'scrap_pct' => 'susut',
        ]);

        $data = [
            'component' => $validated['component'],
            'material_id' => (int) $validated['material_id'],
            'pieces_per_unit' => $validated['pieces_per_unit'],
            'scrap_pct' => $validated['scrap_pct'] === '' ? null : $validated['scrap_pct'],
            'notes' => $validated['notes'] === '' ? null : $validated['notes'],
        ];

        if ($this->editingId) {
            ProductComponent::where('product_id', $this->productId)->findOrFail($this->editingId)->update($data);
        } else {
            ProductComponent::create([...$data, 'product_id' => $this->productId, 'division_id' => $this->divisionId]);
        }

        $this->closeDialog();
        $this->dispatch('toast', message: 'Komponen disimpan.');
    }

    public function remove(int $id): void
    {
        $this->authorizeUpdate();

        $component = ProductComponent::where('product_id', $this->productId)->findOrFail($id);

        if ($this->rejectIfLockedByOthers($component)) {
            return;
        }

        $component->delete();

        $this->dispatch('toast', message: 'Komponen dihapus.');
    }

    public function closeDialog(): void
    {
        $this->releaseEditLock();
        $this->showForm = false;
        $this->resetValidation();
    }

    public function render()
    {
        $product = Product::with(['category', 'divisions', 'aliases.division'])->findOrFail($this->productId);
        $divisions = $product->divisions->sortBy('code')->values();
        $current = $this->currentDivision($divisions);

        $this->divisionId = $current?->id;

        $components = $current === null ? collect() : $product->components()
            ->where('division_id', $current->id)
            ->with('material')
            ->get()
            ->sortBy(fn (ProductComponent $row) => array_search($row->component, ProductComponentType::cases(), true))
            ->values();

        return view('livewire.master.product-detail', [
            'product' => $product,
            'divisions' => $divisions,
            'currentDivision' => $current,
            'addableDivisions' => Division::active()->whereNotIn('id', $divisions->modelKeys())->orderBy('code')->get(['id', 'code']),
            'copySources' => $divisions->filter(fn (Division $division) => $division->id !== $current?->id
                && $product->components()->where('division_id', $division->id)->exists()),
            'components' => $components,
            'totalKgPerUnit' => $components->sum(fn (ProductComponent $row) => $row->kgPerUnit() ?? 0),
            'hasUnweighed' => $components->contains(fn (ProductComponent $row) => $row->kgPerUnit() === null),
            'types' => ProductComponentType::cases(),
            'materials' => Material::active()->orderBy('display_name')->get(['id', 'display_name', 'code']),
        ])->title($product->name);
    }

    /**
     * Divisi yang sedang dibuka: pilihan pengguna bila masih valid, kalau tidak divisi pertama.
     *
     * @param  Collection<int, Division>|null  $divisions
     */
    private function currentDivision(?Collection $divisions = null): ?Division
    {
        $divisions ??= Product::findOrFail($this->productId)->divisions()->orderBy('code')->get();

        return $divisions->firstWhere('id', $this->divisionId) ?? $divisions->first();
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'component', 'material_id', 'pieces_per_unit', 'scrap_pct', 'notes']);
        $this->resetValidation();
    }

    private function authorizeUpdate(): void
    {
        abort_unless(auth()->user()?->can('master.update'), 403);
    }
}
