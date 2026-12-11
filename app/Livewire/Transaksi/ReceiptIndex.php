<?php

namespace App\Livewire\Transaksi;

use App\Models\Receipt;
use App\Support\Fmt;
use Illuminate\Database\Eloquent\Builder;

class ReceiptIndex extends DocumentIndex
{
    protected function modelClass(): string
    {
        return Receipt::class;
    }

    protected function pageTitle(): string
    {
        return 'Penerimaan';
    }

    protected function routePrefix(): string
    {
        return 'trx.receipts';
    }

    protected function relations(): array
    {
        return ['warehouse', 'supplier', 'shipment', 'lines'];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Gudang', 'value' => fn (Receipt $receipt) => $receipt->warehouse->code],
            ['label' => 'Sumber', 'sortKey' => 'source', 'value' => fn (Receipt $receipt) => $receipt->source->label()],
            ['label' => 'Supplier', 'value' => fn (Receipt $receipt) => $receipt->supplier?->code],
            ['label' => 'Kiriman', 'value' => fn (Receipt $receipt) => $receipt->shipment?->shipment_ref],
            ['label' => 'Kontainer', 'value' => fn (Receipt $receipt) => $receipt->shipment?->container_no],
            ['label' => 'Kapal', 'value' => fn (Receipt $receipt) => $receipt->shipment?->vessel_name],
            ['label' => 'Tiba', 'value' => fn (Receipt $receipt) => $receipt->shipment?->arrival_date?->format('d-m-Y')],
            ['label' => 'Surat jalan', 'sortKey' => 'delivery_note_no', 'value' => fn (Receipt $receipt) => $receipt->delivery_note_no],
            ['label' => Fmt::weightLabel('Total (kg)'), 'numeric' => true, 'value' => fn (Receipt $receipt) => Fmt::weightNumber((float) $receipt->lines->sum('received_kg'))],
            ['label' => Fmt::weightLabel('Reject (kg)'), 'numeric' => true, 'value' => fn (Receipt $receipt) => Fmt::weightNumber((float) $receipt->lines->where('quality', 'reject')->sum('received_kg'))],
        ];
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner->where('doc_no', 'ilike', $term)
            ->orWhere('delivery_note_no', 'ilike', $term)
            ->orWhereHas('shipment', fn (Builder $shipment) => $shipment->where('shipment_ref', 'ilike', $term)->orWhere('container_no', 'ilike', $term))
            ->orWhereHas('lines.material', fn (Builder $material) => $material->where('code', 'ilike', $term)->orWhere('display_name', 'ilike', $term)));
    }
}
