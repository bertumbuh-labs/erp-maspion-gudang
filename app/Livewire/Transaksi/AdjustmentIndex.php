<?php

namespace App\Livewire\Transaksi;

use App\Models\Adjustment;
use Illuminate\Database\Eloquent\Builder;

class AdjustmentIndex extends DocumentIndex
{
    protected function modelClass(): string
    {
        return Adjustment::class;
    }

    protected function pageTitle(): string
    {
        return 'Opname & koreksi';
    }

    protected function routePrefix(): string
    {
        return 'trx.adjustments';
    }

    protected function relations(): array
    {
        return ['warehouse'];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Gudang', 'value' => fn (Adjustment $adjustment) => $adjustment->warehouse->code],
            ['label' => 'Jenis', 'sortKey' => 'type', 'value' => fn (Adjustment $adjustment) => $adjustment->type->label()],
            ['label' => 'Baris', 'numeric' => true, 'value' => fn (Adjustment $adjustment) => $adjustment->lines()->count()],
        ];
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner->where('doc_no', 'ilike', $term)
            ->orWhereHas('lines.material', fn (Builder $material) => $material->where('code', 'ilike', $term)->orWhere('display_name', 'ilike', $term)));
    }
}
