<?php

namespace App\Livewire\Transaksi;

use App\Enums\ProductComponentType;
use App\Enums\StockStatus;
use App\Livewire\Concerns\OffersFinalExports;
use App\Models\Issue;
use App\Models\Machine;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Services\Stock\StockBalance;
use App\Support\StockException;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Pemakaian harian per gudang, divisi, dan mesin (docs 04 bagian 6).
 */
class IssueForm extends DocumentForm
{
    use OffersFinalExports;

    /** @var array<string, Collection<int, ProductComponent>> BOM per produk dan divisi, hanya untuk satu permintaan. */
    private array $bomCache = [];

    protected function modelClass(): string
    {
        return Issue::class;
    }

    protected function title(): string
    {
        return 'Pemakaian';
    }

    protected function routePrefix(): string
    {
        return 'trx.issues';
    }

    protected function defaultHeader(): array
    {
        return ['doc_date' => today()->toDateString(), 'warehouse_id' => $this->defaultWarehouseId()];
    }

    protected function headerFields(): array
    {
        return [
            ['name' => 'doc_date', 'label' => 'Tanggal pemakaian', 'type' => 'date', 'rules' => ['required', 'date']],
            ['name' => 'warehouse_id', 'label' => 'Gudang', 'type' => 'select', 'rules' => ['required', 'exists:md_warehouses,id'],
                'options' => fn (self $form) => $form->warehouseOptions((int) ($form->header['warehouse_id'] ?? 0))],
            ['name' => 'division_id', 'label' => 'Divisi', 'type' => 'select', 'rules' => ['required', 'exists:md_divisions,id'],
                'options' => fn (self $form) => $form->divisionOptions(filled($form->header['warehouse_id'] ?? null) ? (int) $form->header['warehouse_id'] : null, $form->selectedIds($form->header['division_id'] ?? null))],
            ['name' => 'shift', 'label' => 'Shift', 'type' => 'select', 'rules' => ['nullable', 'integer', 'between:1,3'],
                'options' => [1 => 'Shift 1', 2 => 'Shift 2', 3 => 'Shift 3']],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function lineFields(): array
    {
        return [
            ['name' => 'material_id', 'label' => 'Bahan', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'machine_id', 'label' => 'Mesin', 'type' => 'select', 'rules' => ['nullable', 'exists:md_machines,id'],
                'emptyText' => blank($this->header['division_id'] ?? null) ? 'Pilih divisi dulu' : 'Divisi ini belum punya mesin',
                'options' => fn (self $form) => $form->machineOptions()],
            ['name' => 'issued_kg', 'label' => 'Berat dipakai (kg)', 'type' => 'number', 'live' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:99999999']],
            ['name' => 'pieces', 'label' => 'Lembar', 'type' => 'number', 'live' => true, 'step' => '1', 'rules' => ['nullable', 'integer', 'min:1']],
            ['name' => 'product_id', 'label' => 'Produk (opsional)', 'type' => 'select', 'rules' => ['nullable', 'exists:md_products,id'],
                'emptyText' => blank($this->header['division_id'] ?? null) ? 'Pilih divisi dulu' : 'Divisi ini belum punya produk',
                'options' => fn (self $form) => $form->productOptions()],
            ['name' => 'component', 'label' => 'Komponen (opsional)', 'type' => 'select', 'rules' => ['nullable', Rule::enum(ProductComponentType::class)],
                'emptyText' => 'Pilih produk dulu',
                'rowField' => fn (array $line): array => [
                    'options' => $this->componentOptions($line),
                    'emptyText' => blank($line['product_id'] ?? null) ? 'Pilih produk dulu' : 'Produk ini belum punya BOM di divisi ini',
                ]],
        ];
    }

    protected function weightField(): ?string
    {
        return 'issued_kg';
    }

    protected function hasLineInfo(): bool
    {
        return true;
    }

    protected function lineInfo(array $line, int $index): ?string
    {
        $parts = [];

        if (filled($line['material_id'] ?? null) && filled($this->header['warehouse_id'] ?? null)) {
            $stock = app(StockBalance::class)->current((int) $this->header['warehouse_id'], (int) $line['material_id'], StockStatus::Good);

            $parts[] = 'Stok good saat ini: '.$this->kg($stock);
        }

        if (blank($line['material_id'] ?? null) && filled($line['component'] ?? null)) {
            $codes = $this->bomMaterialCodes($line);

            if ($codes !== []) {
                $parts[] = 'Bahan di BOM: '.implode(', ', $codes);
            }
        }

        return $parts === [] ? null : implode('. ', $parts);
    }

    /**
     * Bahan di luar BOM tetap boleh disimpan karena bahan pengganti kadang dipakai di lapangan.
     * User hanya diberi tahu supaya sadar bahan itu bukan bahan standar produknya.
     */
    protected function lineWarning(array $line, int $index): ?string
    {
        if (blank($line['product_id'] ?? null) || blank($line['material_id'] ?? null)) {
            return null;
        }

        $bom = $this->bomFor($line);

        if ($bom->isEmpty()) {
            return 'Produk ini belum punya BOM di divisi ini, jadi bahan tidak bisa dicocokkan.';
        }

        $component = $this->componentOf($line);
        $matching = $component === null ? $bom : $bom->where('component', $component);

        if ($matching->contains('material_id', (int) $line['material_id'])) {
            return null;
        }

        $codes = $this->bomMaterialCodes($line);
        $scope = $component === null ? 'produk ini' : 'komponen '.$component->label();

        return 'Bahan ini bukan bahan BOM untuk '.$scope.($codes === [] ? '.' : ' (BOM: '.implode(', ', $codes).').').' Tetap bisa disimpan bila memang bahan pengganti.';
    }

    protected function headerChanged(string $field): void
    {
        if ($field === 'warehouse_id') {
            $division = $this->header['division_id'] ?? '';

            if (filled($division) && ! array_key_exists((int) $division, $this->divisionOptions((int) $this->header['warehouse_id']))) {
                $this->header['division_id'] = '';
            }
        }

        if (in_array($field, ['warehouse_id', 'division_id'], true)) {
            foreach ($this->lines as $index => $line) {
                $this->lines[$index]['machine_id'] = '';
                $this->lines[$index]['product_id'] = '';
                $this->lines[$index]['component'] = '';
            }
        }
    }

    protected function lineChanged(int $index, string $field): void
    {
        $line = $this->lines[$index];

        if ($field === 'product_id' && filled($line['component'] ?? null) && ! array_key_exists((string) $line['component'], $this->componentOptions($line))) {
            $this->lines[$index]['component'] = '';

            return;
        }

        if ($field !== 'component' || blank($line['component'] ?? null)) {
            return;
        }

        $materialIds = $this->bomFor($line)->where('component', $this->componentOf($line))->pluck('material_id')->unique()->values();

        if ($materialIds->contains((int) ($line['material_id'] ?? 0))) {
            return;
        }

        if ($materialIds->count() === 1) {
            $this->lines[$index]['material_id'] = $materialIds->first();
        }
    }

    protected function assertSavable(): void
    {
        $divisionId = (int) $this->header['division_id'];

        if (! array_key_exists($divisionId, $this->divisionOptions((int) $this->header['warehouse_id']))) {
            throw new StockException('Divisi tidak termasuk gudang yang dipilih.');
        }

        foreach ($this->lines as $line) {
            if (filled($line['machine_id']) && ! Machine::query()->whereKey((int) $line['machine_id'])->where('division_id', $divisionId)->exists()) {
                throw new StockException('Mesin yang dipilih bukan milik divisi ini.');
            }

            if (filled($line['product_id']) && ! Product::query()->whereKey((int) $line['product_id'])->whereHas('divisions', fn ($query) => $query->whereKey($divisionId))->exists()) {
                throw new StockException('Produk yang dipilih bukan milik divisi ini.');
            }

            if (filled($line['component'] ?? null)) {
                if (blank($line['product_id'] ?? null)) {
                    throw new StockException('Komponen hanya bisa dipilih bila produknya diisi.');
                }

                if (! array_key_exists((string) $line['component'], $this->componentOptions($line))) {
                    throw new StockException('Komponen yang dipilih tidak ada di BOM produk ini untuk divisi ini.');
                }
            }
        }
    }

    /** @return array<int, string> */
    public function machineOptions(): array
    {
        if (blank($this->header['division_id'] ?? null)) {
            return [];
        }

        return Machine::query()->where('division_id', (int) $this->header['division_id'])
            ->where(fn ($query) => $query->active()->orWhereIn('id', $this->lineIds('machine_id')))
            ->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Machine $machine) => [$machine->id => $machine->code.' · '.$machine->name])
            ->all();
    }

    /** @return array<int, string> */
    public function productOptions(): array
    {
        if (blank($this->header['division_id'] ?? null)) {
            return [];
        }

        return Product::query()
            ->where(fn ($query) => $query->active()->whereHas('divisions', fn ($divisions) => $divisions->whereKey((int) $this->header['division_id']))
                ->orWhereIn('id', $this->lineIds('product_id')))
            ->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Product $product) => [$product->id => $product->code.' · '.$product->name])
            ->all();
    }

    /**
     * Komponen yang ada di BOM produk baris ini, untuk divisi pada header.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, string>
     */
    public function componentOptions(array $line): array
    {
        return $this->bomFor($line)
            ->map(fn (ProductComponent $row) => $row->component)
            ->unique()
            ->mapWithKeys(fn (ProductComponentType $component) => [$component->value => $component->label()])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $line
     * @return Collection<int, ProductComponent>
     */
    private function bomFor(array $line): Collection
    {
        if (blank($line['product_id'] ?? null) || blank($this->header['division_id'] ?? null)) {
            return new Collection;
        }

        $productId = (int) $line['product_id'];
        $divisionId = (int) $this->header['division_id'];

        return $this->bomCache[$productId.'-'.$divisionId] ??= ProductComponent::query()
            ->with('material:id,code')
            ->where('product_id', $productId)->where('division_id', $divisionId)
            ->orderBy('id')->get();
    }

    /** @param  array<string, mixed>  $line */
    private function componentOf(array $line): ?ProductComponentType
    {
        return filled($line['component'] ?? null) ? ProductComponentType::tryFrom((string) $line['component']) : null;
    }

    /**
     * Kode bahan di BOM, dibatasi ke komponen baris bila komponennya sudah dipilih.
     *
     * @param  array<string, mixed>  $line
     * @return list<string>
     */
    private function bomMaterialCodes(array $line): array
    {
        $component = $this->componentOf($line);
        $bom = $this->bomFor($line);

        return ($component === null ? $bom : $bom->where('component', $component))
            ->map(fn (ProductComponent $row) => (string) $row->material?->code)
            ->filter()->unique()->values()->all();
    }
}
