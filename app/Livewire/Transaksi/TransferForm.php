<?php

namespace App\Livewire\Transaksi;

use App\Enums\StockStatus;
use App\Livewire\Concerns\OffersFinalExports;
use App\Models\Transfer;
use App\Services\Stock\StockBalance;
use App\Support\StockException;

/**
 * Pindah bahan antar gudang (docs 04 bagian 7). Dibuat dan difinalkan oleh user gudang asal.
 */
class TransferForm extends DocumentForm
{
    use OffersFinalExports;

    protected function modelClass(): string
    {
        return Transfer::class;
    }

    protected function title(): string
    {
        return 'Transfer';
    }

    protected function routePrefix(): string
    {
        return 'trx.transfers';
    }

    protected function defaultHeader(): array
    {
        return ['doc_date' => today()->toDateString(), 'from_warehouse_id' => $this->defaultWarehouseId()];
    }

    protected function accessWarehouseIdFromHeader(): ?int
    {
        return blank($this->header['from_warehouse_id'] ?? null) ? null : (int) $this->header['from_warehouse_id'];
    }

    protected function warehouseIdsFromHeader(): array
    {
        return array_values(array_filter([
            $this->accessWarehouseIdFromHeader(),
            blank($this->header['to_warehouse_id'] ?? null) ? null : (int) $this->header['to_warehouse_id'],
        ]));
    }

    protected function headerFields(): array
    {
        return [
            ['name' => 'doc_date', 'label' => 'Tanggal transfer', 'type' => 'date', 'rules' => ['required', 'date']],
            ['name' => 'from_warehouse_id', 'label' => 'Gudang asal', 'type' => 'select', 'rules' => ['required', 'exists:md_warehouses,id'],
                'options' => fn (self $form) => $form->warehouseOptions((int) ($form->header['from_warehouse_id'] ?? 0))],
            ['name' => 'to_warehouse_id', 'label' => 'Gudang tujuan', 'type' => 'select', 'rules' => ['required', 'exists:md_warehouses,id', 'different:header.from_warehouse_id'],
                'options' => fn (self $form) => $form->warehouseOptions((int) ($form->header['to_warehouse_id'] ?? 0), writableOnly: false)],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function lineFields(): array
    {
        return [
            ['name' => 'material_id', 'label' => 'Bahan', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'qty_kg', 'label' => 'Berat (kg)', 'type' => 'number', 'rules' => ['required', 'numeric', 'gt:0', 'max:99999999']],
            ['name' => 'stock_status', 'label' => 'Status stok', 'type' => 'select', 'options' => collect(StockStatus::cases())->mapWithKeys(fn (StockStatus $status) => [$status->value => $status->label()])->all(),
                'rules' => ['required', 'in:good,reject']],
        ];
    }

    protected function defaultLine(): array
    {
        return ['stock_status' => 'good'];
    }

    protected function hasLineInfo(): bool
    {
        return true;
    }

    protected function lineInfo(array $line, int $index): ?string
    {
        if (blank($line['material_id'] ?? null) || blank($this->header['from_warehouse_id'] ?? null) || ! in_array($line['stock_status'] ?? '', ['good', 'reject'], true)) {
            return null;
        }

        $stock = app(StockBalance::class)->current((int) $this->header['from_warehouse_id'], (int) $line['material_id'], StockStatus::from($line['stock_status']));

        return 'Stok di gudang asal: '.$this->kg($stock);
    }

    protected function assertSavable(): void
    {
        if ($this->header['from_warehouse_id'] === $this->header['to_warehouse_id']) {
            throw new StockException('Gudang asal dan tujuan harus berbeda.');
        }
    }
}
