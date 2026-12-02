<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Models\Concerns\IsDocument;
use App\Support\MovesStock;
use App\Support\StockException;
use App\Support\StockMovement;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Pemakaian ke produksi (docs 04 bagian 6): satu dokumen = satu tanggal + gudang + divisi.
 * Hanya stok `good` yang bisa dipakai.
 */
#[Table('trx_issues')]
#[Unguarded]
class Issue extends Model implements MovesStock
{
    use IsDocument;

    public static function documentType(): DocumentType
    {
        return DocumentType::Issue;
    }

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'status' => DocumentStatus::class,
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(IssueLine::class);
    }

    public function stockMovements(): Collection
    {
        return $this->lines->map(fn (IssueLine $line) => new StockMovement(
            warehouseId: $this->warehouse_id,
            materialId: $line->material_id,
            status: StockStatus::Good,
            qtyKg: -(float) $line->issued_kg,
            type: MovementType::Issue,
            refTable: 'trx_issue_lines',
            refLineId: $line->id,
            divisionId: $this->division_id,
        ));
    }

    public function warehouseIds(): array
    {
        return [$this->warehouse_id];
    }

    public function assertPostable(): void
    {
        $lines = $this->lines()->get();

        if ($lines->isEmpty()) {
            throw new StockException('Pemakaian belum punya baris bahan.');
        }

        if ($lines->contains(fn (IssueLine $line) => (float) $line->issued_kg <= 0)) {
            throw new StockException('Berat pemakaian harus lebih dari 0.');
        }

        if ($this->division()->value('warehouse_id') !== $this->warehouse_id) {
            throw new StockException('Divisi tidak termasuk gudang ini.');
        }
    }
}
