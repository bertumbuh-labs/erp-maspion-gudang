<?php

namespace App\Livewire\Transaksi;

use App\Models\Conversion;
use App\Support\Fmt;
use Illuminate\Database\Eloquent\Builder;

class ConversionIndex extends DocumentIndex
{
    protected function modelClass(): string
    {
        return Conversion::class;
    }

    protected function pageTitle(): string
    {
        return 'Konversi bahan';
    }

    protected function routePrefix(): string
    {
        return 'trx.conversions';
    }

    protected function relations(): array
    {
        return ['warehouse', 'sourceMaterial'];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Gudang', 'value' => fn (Conversion $conversion) => $conversion->warehouse->code],
            ['label' => 'Bahan asal', 'value' => fn (Conversion $conversion) => $conversion->sourceMaterial->display_name],
            ['label' => Fmt::weightLabel('Asal (kg)'), 'sortKey' => 'source_kg', 'numeric' => true, 'value' => fn (Conversion $conversion) => Fmt::weightNumber((float) $conversion->source_kg, 2)],
            ['label' => Fmt::weightLabel('Afalan (kg)'), 'sortKey' => 'scrap_kg', 'numeric' => true, 'value' => fn (Conversion $conversion) => Fmt::weightNumber((float) $conversion->scrap_kg, 2)],
        ];
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner->where('doc_no', 'ilike', $term)
            ->orWhereHas('sourceMaterial', fn (Builder $material) => $material->where('code', 'ilike', $term)->orWhere('display_name', 'ilike', $term))
            ->orWhereHas('lines.material', fn (Builder $material) => $material->where('code', 'ilike', $term)->orWhere('display_name', 'ilike', $term)));
    }
}
