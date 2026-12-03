<?php

namespace App\Livewire\Transaksi;

use App\Enums\StockStatus;
use App\Models\Issue;
use App\Models\Machine;
use App\Models\Product;
use App\Services\Stock\StockBalance;
use App\Support\StockException;

/**
 * Pemakaian harian per gudang, divisi, dan mesin (docs 04 bagian 6).
 */
class IssueForm extends DocumentForm
{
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
                'options' => fn (self $form) => $form->divisionOptions(filled($form->header['warehouse_id'] ?? null) ? (int) $form->header['warehouse_id'] : null)],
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
        if (blank($line['material_id'] ?? null) || blank($this->header['warehouse_id'] ?? null)) {
            return null;
        }

        $stock = app(StockBalance::class)->current((int) $this->header['warehouse_id'], (int) $line['material_id'], StockStatus::Good);

        return 'Stok good saat ini: '.$this->kg($stock);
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
            }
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
        }
    }

    /** @return array<int, string> */
    public function machineOptions(): array
    {
        if (blank($this->header['division_id'] ?? null)) {
            return [];
        }

        return Machine::query()->active()->where('division_id', (int) $this->header['division_id'])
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

        return Product::query()->active()->whereHas('divisions', fn ($query) => $query->whereKey((int) $this->header['division_id']))
            ->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Product $product) => [$product->id => $product->code.' · '.$product->name])
            ->all();
    }
}
