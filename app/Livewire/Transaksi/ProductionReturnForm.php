<?php

namespace App\Livewire\Transaksi;

use App\Enums\StockStatus;
use App\Livewire\Concerns\OffersFinalExports;
use App\Models\ProductionReturn;
use App\Support\StockException;

/**
 * Retur dari produksi ke gudang bahan. Satu baris = satu bahan yang dikeluarkan dan bahan yang kembali.
 * "Kembali sebagai" terisi sama dengan bahan yang dikeluarkan, dan diganti bila bentuknya berubah.
 */
class ProductionReturnForm extends DocumentForm
{
    use OffersFinalExports;

    protected function modelClass(): string
    {
        return ProductionReturn::class;
    }

    protected function title(): string
    {
        return 'Retur produksi';
    }

    protected function routePrefix(): string
    {
        return 'trx.returns';
    }

    protected function defaultHeader(): array
    {
        return ['doc_date' => today()->toDateString(), 'warehouse_id' => $this->defaultWarehouseId()];
    }

    protected function defaultLine(): array
    {
        return ['quality' => 'good'];
    }

    protected function headerFields(): array
    {
        return [
            ['name' => 'doc_date', 'label' => 'Tanggal retur', 'type' => 'date', 'rules' => ['required', 'date']],
            ['name' => 'warehouse_id', 'label' => 'Gudang', 'type' => 'select', 'rules' => ['required', 'exists:md_warehouses,id'],
                'options' => fn (self $form) => $form->warehouseOptions((int) ($form->header['warehouse_id'] ?? 0))],
            ['name' => 'division_id', 'label' => 'Divisi produksi', 'type' => 'select', 'rules' => ['nullable', 'exists:md_divisions,id'],
                'options' => fn (self $form) => $form->divisionOptions(filled($form->header['warehouse_id'] ?? null) ? (int) $form->header['warehouse_id'] : null, $form->selectedIds($form->header['division_id'] ?? null)),
                'hint' => 'Opsional. Bila diisi, pengurangan pemakaian dicatat pada divisi ini.'],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function lineFields(): array
    {
        return [
            ['name' => 'issued_material_id', 'label' => 'Bahan yang dikeluarkan', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'material_id', 'label' => 'Kembali sebagai', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'returned_kg', 'label' => 'Berat kembali (kg)', 'type' => 'number', 'rules' => ['required', 'numeric', 'gt:0', 'max:99999999']],
            ['name' => 'quality', 'label' => 'Kualitas', 'type' => 'select', 'rules' => ['required', 'in:good,reject'],
                'options' => collect(StockStatus::cases())->mapWithKeys(fn (StockStatus $status) => [$status->value => $status->label()])->all()],
        ];
    }

    protected function hasLineInfo(): bool
    {
        return true;
    }

    protected function lineInfo(array $line, int $index): ?string
    {
        if (blank($line['issued_material_id'] ?? null) || blank($line['material_id'] ?? null)) {
            return null;
        }

        if ((string) $line['issued_material_id'] !== (string) $line['material_id']) {
            return 'Bentuk berubah. Dicatat sebagai stok bahan hasil, pemakaian tidak berkurang.';
        }

        return ($line['quality'] ?? 'good') === StockStatus::Good->value
            ? 'Bahan sama dan baik. Pemakaian bulanan berkurang sebesar berat retur.'
            : 'Kembali reject. Masuk stok reject, pemakaian tidak berkurang.';
    }

    protected function headerChanged(string $field): void
    {
        if ($field === 'warehouse_id') {
            $division = $this->header['division_id'] ?? '';

            if (filled($division) && ! array_key_exists((int) $division, $this->divisionOptions((int) $this->header['warehouse_id']))) {
                $this->header['division_id'] = '';
            }
        }
    }

    protected function loadDocument(): void
    {
        parent::loadDocument();

        foreach ($this->lines as $index => $line) {
            $this->lines[$index]['_last_issued'] = (string) $line['issued_material_id'];
        }
    }

    /**
     * Bahan yang kembali ikut terisi sama dengan bahan yang dikeluarkan selama belum diubah sendiri.
     */
    protected function lineChanged(int $index, string $field): void
    {
        if ($field !== 'issued_material_id') {
            return;
        }

        $issued = (string) $this->lines[$index]['issued_material_id'];
        $returned = (string) ($this->lines[$index]['material_id'] ?? '');

        if ($returned === '' || $returned === (string) ($this->lines[$index]['_last_issued'] ?? '')) {
            $this->lines[$index]['material_id'] = $issued;
        }

        $this->lines[$index]['_last_issued'] = $issued;
    }

    protected function assertSavable(): void
    {
        if (filled($this->header['division_id'] ?? null) && ! array_key_exists((int) $this->header['division_id'], $this->divisionOptions((int) $this->header['warehouse_id']))) {
            throw new StockException('Divisi tidak termasuk gudang yang dipilih.');
        }
    }
}
