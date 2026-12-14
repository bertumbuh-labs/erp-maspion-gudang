<?php

namespace App\Livewire\Master;

use App\Enums\MovementClass;
use App\Enums\WeightUnit;
use App\Livewire\Concerns\HandlesWeightUnit;
use App\Livewire\Concerns\HoldsEditLock;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\Supplier;
use App\Models\Warehouse;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app')]
class MaterialDetail extends Component
{
    use HandlesWeightUnit;
    use HoldsEditLock;

    #[Locked]
    public int $materialId;

    public bool $showForm = false;

    public ?int $editingId = null;

    public ?int $warehouse_id = null;

    public string $movement_class = 'normal';

    public string $buffer_kg = '0';

    public string $order_multiple_kg = '';

    public ?int $preferred_supplier_id = null;

    public function mount(Material $material): void
    {
        abort_unless(auth()->user()?->can('master.view'), 403);

        $this->materialId = $material->id;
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

        $param = MaterialStockParam::where('material_id', $this->materialId)->findOrFail($id);

        $this->releaseEditLock();

        if (! $this->startEditing($param)) {
            return;
        }

        $this->resetForm();
        $this->editingId = $param->id;
        $this->warehouse_id = $param->warehouse_id;
        $this->movement_class = $param->movement_class->value;
        $this->buffer_kg = $this->unit()->inputFromKg((string) $param->buffer_kg);
        $this->order_multiple_kg = $param->order_multiple_kg === null ? '' : $this->unit()->inputFromKg((string) $param->order_multiple_kg);
        $this->preferred_supplier_id = $param->preferred_supplier_id;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorizeUpdate();

        if ($this->editingId && ! $this->holdsEditLockOrClose()) {
            return;
        }

        $max = $this->unit()->fromKg(9999999);

        $validated = $this->validate([
            'warehouse_id' => [
                'required', 'exists:md_warehouses,id',
                Rule::unique('md_material_stock_params', 'warehouse_id')
                    ->where('material_id', $this->materialId)
                    ->ignore($this->editingId),
            ],
            'movement_class' => ['required', Rule::enum(MovementClass::class)],
            'buffer_kg' => ['required', 'numeric', 'min:0', 'max:'.$max],
            'order_multiple_kg' => ['nullable', 'numeric', 'gt:0', 'max:'.$max],
            'preferred_supplier_id' => ['nullable', 'exists:md_suppliers,id'],
        ], [
            'warehouse_id.unique' => 'Parameter untuk gudang ini sudah ada. Edit yang lama.',
        ], [
            'warehouse_id' => 'gudang', 'buffer_kg' => 'buffer', 'order_multiple_kg' => 'kelipatan order',
        ]);

        $data = [
            'warehouse_id' => (int) $validated['warehouse_id'],
            'movement_class' => $validated['movement_class'],
            'buffer_kg' => $this->unit()->inputToKg($validated['buffer_kg']),
            'order_multiple_kg' => blank($validated['order_multiple_kg']) ? null : $this->unit()->inputToKg($validated['order_multiple_kg']),
            'preferred_supplier_id' => $validated['preferred_supplier_id'] ?: null,
        ];

        if ($this->editingId) {
            MaterialStockParam::where('material_id', $this->materialId)->findOrFail($this->editingId)->update($data);
        } else {
            MaterialStockParam::create([...$data, 'material_id' => $this->materialId]);
        }

        $this->closeDialog();
        $this->dispatch('toast', message: 'Parameter stok disimpan.');
    }

    public function remove(int $id): void
    {
        $this->authorizeUpdate();

        $param = MaterialStockParam::where('material_id', $this->materialId)->findOrFail($id);

        if ($this->rejectIfLockedByOthers($param)) {
            return;
        }

        $param->delete();

        $this->dispatch('toast', message: 'Parameter stok dihapus.');
    }

    public function closeDialog(): void
    {
        $this->releaseEditLock();
        $this->showForm = false;
        $this->resetValidation();
    }

    public function render()
    {
        $material = Material::with(['alloy', 'temper', 'coating'])->findOrFail($this->materialId);

        return view('livewire.master.material-detail', [
            'material' => $material,
            'params' => $material->stockParams()->with(['warehouse', 'preferredSupplier'])->get()->sortBy('warehouse.code'),
            'components' => $material->components()->with(['product', 'division'])->get(),
            'warehouses' => Warehouse::active()->orderBy('code')->get(),
            'suppliers' => Supplier::active()->orderBy('code')->get(),
            'classes' => MovementClass::cases(),
        ])->title($material->display_name);
    }

    protected function convertWeightInputs(WeightUnit $from, WeightUnit $to): void
    {
        $this->buffer_kg = $from->convertInputTo($to, $this->buffer_kg);
        $this->order_multiple_kg = $from->convertInputTo($to, $this->order_multiple_kg);
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'warehouse_id', 'movement_class', 'buffer_kg', 'order_multiple_kg', 'preferred_supplier_id']);
        $this->resetValidation();
    }

    private function authorizeUpdate(): void
    {
        abort_unless(auth()->user()?->can('master.update'), 403);
    }
}
