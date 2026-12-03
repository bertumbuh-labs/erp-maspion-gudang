<?php

namespace App\Livewire\Transaksi;

use App\Models\ProductionReturn;
use App\Support\Fmt;
use Illuminate\Database\Eloquent\Builder;

class ProductionReturnIndex extends DocumentIndex
{
    protected function modelClass(): string
    {
        return ProductionReturn::class;
    }

    protected function pageTitle(): string
    {
        return 'Retur produksi';
    }

    protected function routePrefix(): string
    {
        return 'trx.returns';
    }

    protected function relations(): array
    {
        return ['warehouse', 'division'];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Gudang', 'value' => fn (ProductionReturn $return) => $return->warehouse->code],
            ['label' => 'Divisi', 'value' => fn (ProductionReturn $return) => $return->division?->code ?? '-'],
            ['label' => Fmt::weightLabel('Total (kg)'), 'numeric' => true, 'value' => fn (ProductionReturn $return) => Fmt::weightNumber((float) $return->lines()->sum('returned_kg'))],
        ];
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $matches = fn (Builder $material) => $material->where('code', 'ilike', $term)->orWhere('display_name', 'ilike', $term);

        $query->where(fn (Builder $inner) => $inner->where('doc_no', 'ilike', $term)
            ->orWhereHas('lines.material', $matches)
            ->orWhereHas('lines.issuedMaterial', $matches));
    }
}
