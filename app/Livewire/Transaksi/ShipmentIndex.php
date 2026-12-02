<?php

namespace App\Livewire\Transaksi;

use App\Models\Shipment;
use Illuminate\Database\Eloquent\Builder;

class ShipmentIndex extends DocumentIndex
{
    protected function modelClass(): string
    {
        return Shipment::class;
    }

    protected function pageTitle(): string
    {
        return 'Kiriman';
    }

    protected function routePrefix(): string
    {
        return 'trx.shipments';
    }

    protected function warehouseColumn(): ?string
    {
        return null;
    }

    protected function relations(): array
    {
        return ['supplier', 'lines'];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Supplier', 'value' => fn (Shipment $shipment) => $shipment->supplier->code],
            ['label' => 'Referensi', 'value' => fn (Shipment $shipment) => $shipment->shipment_ref],
            ['label' => 'Kontainer', 'value' => fn (Shipment $shipment) => $shipment->container_no],
            ['label' => 'ETA', 'value' => fn (Shipment $shipment) => $shipment->eta_date?->format('d-m-Y')],
            ['label' => 'Perjalanan', 'value' => fn (Shipment $shipment) => $shipment->isPosted() ? Shipment::transitLabel($shipment->transitStatus()) : null],
            ['label' => 'Packing list (kg)', 'numeric' => true, 'value' => fn (Shipment $shipment) => number_format((float) $shipment->lines->sum('packing_list_kg'), 0, ',', '.')],
        ];
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner->where('doc_no', 'ilike', $term)
            ->orWhere('shipment_ref', 'ilike', $term)
            ->orWhere('container_no', 'ilike', $term)
            ->orWhere('bl_no', 'ilike', $term)
            ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('code', 'ilike', $term)->orWhere('name', 'ilike', $term)));
    }
}
