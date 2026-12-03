<?php

namespace App\Livewire\Transaksi;

use App\Models\Transfer;
use App\Support\Fmt;
use Illuminate\Database\Eloquent\Builder;

class TransferIndex extends DocumentIndex
{
    protected function modelClass(): string
    {
        return Transfer::class;
    }

    protected function pageTitle(): string
    {
        return 'Transfer';
    }

    protected function routePrefix(): string
    {
        return 'trx.transfers';
    }

    protected function warehouseColumn(): ?string
    {
        return 'from_warehouse_id';
    }

    protected function relations(): array
    {
        return ['fromWarehouse', 'toWarehouse'];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Asal', 'value' => fn (Transfer $transfer) => $transfer->fromWarehouse->code],
            ['label' => 'Tujuan', 'value' => fn (Transfer $transfer) => $transfer->toWarehouse->code],
            ['label' => Fmt::weightLabel('Total (kg)'), 'numeric' => true, 'value' => fn (Transfer $transfer) => Fmt::weightNumber((float) $transfer->lines()->sum('qty_kg'))],
        ];
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner->where('doc_no', 'ilike', $term)
            ->orWhereHas('lines.material', fn (Builder $material) => $material->where('code', 'ilike', $term)->orWhere('display_name', 'ilike', $term)));
    }
}
