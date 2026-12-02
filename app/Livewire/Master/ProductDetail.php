<?php

namespace App\Livewire\Master;

use App\Enums\ProductComponentType;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductComponent;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class ProductDetail extends Component
{
    #[Locked]
    public int $productId;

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

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeUpdate();

        $component = ProductComponent::where('product_id', $this->productId)->findOrFail($id);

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

        $validated = $this->validate([
            'component' => ['required', Rule::enum(ProductComponentType::class)],
            'material_id' => [
                'required', Rule::exists('md_materials', 'id')->whereNull('deleted_at'),
                Rule::unique('md_product_components', 'material_id')
                    ->where('product_id', $this->productId)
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
            ProductComponent::create([...$data, 'product_id' => $this->productId]);
        }

        $this->closeDialog();
        $this->dispatch('toast', message: 'Komponen disimpan.');
    }

    public function remove(int $id): void
    {
        $this->authorizeUpdate();

        ProductComponent::where('product_id', $this->productId)->findOrFail($id)->delete();

        $this->dispatch('toast', message: 'Komponen dihapus.');
    }

    public function closeDialog(): void
    {
        $this->showForm = false;
        $this->resetValidation();
    }

    public function render()
    {
        $product = Product::with(['category', 'division'])->findOrFail($this->productId);
        $components = $product->components()->with('material')->get()
            ->sortBy(fn (ProductComponent $row) => array_search($row->component, ProductComponentType::cases(), true))
            ->values();

        return view('livewire.master.product-detail', [
            'product' => $product,
            'components' => $components,
            'totalKgPerUnit' => $components->sum(fn (ProductComponent $row) => $row->kgPerUnit() ?? 0),
            'hasUnweighed' => $components->contains(fn (ProductComponent $row) => $row->kgPerUnit() === null),
            'types' => ProductComponentType::cases(),
            'materials' => Material::active()->orderBy('display_name')->get(['id', 'display_name', 'code']),
        ])->title($product->name);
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
