<?php

namespace App\Livewire\Transaksi;

use App\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PurchaseOrderIndex extends DocumentIndex
{
    protected function modelClass(): string
    {
        return PurchaseOrder::class;
    }

    protected function pageTitle(): string
    {
        return 'Order (PO)';
    }

    protected function routePrefix(): string
    {
        return 'trx.orders';
    }

    protected function warehouseColumn(): ?string
    {
        return null;
    }

    protected function relations(): array
    {
        return ['supplier'];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Supplier', 'value' => fn (PurchaseOrder $order) => $order->supplier->code],
            ['label' => 'Kontrak', 'value' => fn (PurchaseOrder $order) => $order->contract_no],
            ['label' => 'ETD', 'value' => fn (PurchaseOrder $order) => $order->etd_date?->format('d-m-Y')],
            ['label' => 'Dipesan (kg)', 'numeric' => true, 'value' => fn (PurchaseOrder $order) => number_format((float) $order->lines()->sum('ordered_kg'), 0, ',', '.')],
            ['label' => 'Sisa (kg)', 'numeric' => true, 'value' => fn (PurchaseOrder $order) => $order->isPosted()
                ? number_format(max((float) DB::table('vw_open_orders')->where('po_id', $order->id)->where('open_kg', '>', 0)->sum('open_kg'), 0), 0, ',', '.')
                : null],
        ];
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner->where('doc_no', 'ilike', $term)
            ->orWhere('contract_no', 'ilike', $term)
            ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('code', 'ilike', $term)->orWhere('name', 'ilike', $term)));
    }
}
