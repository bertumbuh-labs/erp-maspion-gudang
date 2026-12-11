<?php

namespace App\Livewire\Transaksi;

use App\Models\Shipment;
use App\Support\Fmt;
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
            ['label' => 'Referensi', 'sortKey' => 'shipment_ref', 'value' => fn (Shipment $shipment) => $shipment->shipment_ref],
            ['label' => 'Kontainer', 'sortKey' => 'container_no', 'value' => fn (Shipment $shipment) => $shipment->container_no],
            ['label' => 'Kapal', 'sortKey' => 'vessel_name', 'value' => fn (Shipment $shipment) => $shipment->vessel_name],
            ['label' => 'ETA', 'sortKey' => 'eta_date', 'value' => fn (Shipment $shipment) => $shipment->eta_date?->format('d-m-Y')],
            ['label' => 'Tiba', 'sortKey' => 'arrival_date', 'value' => fn (Shipment $shipment) => $shipment->arrival_date?->format('d-m-Y')],
            ['label' => 'Perjalanan', 'value' => fn (Shipment $shipment) => $shipment->isPosted() ? Shipment::transitLabel($shipment->transitStatus()) : null],
            ['label' => Fmt::weightLabel('Packing list (kg)'), 'numeric' => true, 'value' => fn (Shipment $shipment) => Fmt::weightNumber((float) $shipment->lines->sum('packing_list_kg'))],
        ];
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner->where('doc_no', 'ilike', $term)
            ->orWhere('shipment_ref', 'ilike', $term)
            ->orWhere('container_no', 'ilike', $term)
            ->orWhere('vessel_name', 'ilike', $term)
            ->orWhere('bl_no', 'ilike', $term)
            ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('code', 'ilike', $term)->orWhere('name', 'ilike', $term)));
    }
}
