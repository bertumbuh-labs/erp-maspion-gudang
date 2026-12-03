<?php

namespace App\Livewire\Transaksi;

use App\Models\Issue;
use App\Support\Fmt;
use Illuminate\Database\Eloquent\Builder;

class IssueIndex extends DocumentIndex
{
    protected function modelClass(): string
    {
        return Issue::class;
    }

    protected function pageTitle(): string
    {
        return 'Pemakaian';
    }

    protected function routePrefix(): string
    {
        return 'trx.issues';
    }

    protected function relations(): array
    {
        return ['warehouse', 'division'];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Gudang', 'value' => fn (Issue $issue) => $issue->warehouse->code],
            ['label' => 'Divisi', 'value' => fn (Issue $issue) => $issue->division->code],
            ['label' => Fmt::weightLabel('Total (kg)'), 'numeric' => true, 'value' => fn (Issue $issue) => Fmt::weightNumber((float) $issue->lines()->sum('issued_kg'))],
        ];
    }

    protected function applySearch(Builder $query, string $term): void
    {
        $query->where(fn (Builder $inner) => $inner->where('doc_no', 'ilike', $term)
            ->orWhereHas('lines.material', fn (Builder $material) => $material->where('code', 'ilike', $term)->orWhere('display_name', 'ilike', $term)));
    }
}
