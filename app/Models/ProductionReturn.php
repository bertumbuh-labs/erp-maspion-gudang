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
 * Retur dari produksi ke gudang bahan. Tiap baris mencatat bahan yang dulu dikeluarkan dan bahan yang
 * kembali. Bila keduanya sama dan kualitasnya baik, retur mengurangi pemakaian (gerakan `return`).
 * Bila bentuknya berubah atau kembali reject, retur hanya menambah stok bahan yang kembali.
 */
#[Table('trx_production_returns')]
#[Unguarded]
class ProductionReturn extends Model implements MovesStock
{
    use IsDocument;

    public static function documentType(): DocumentType
    {
        return DocumentType::ProductionReturn;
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
        return $this->hasMany(ProductionReturnLine::class);
    }

    public function stockMovements(): Collection
    {
        return $this->lines->map(fn (ProductionReturnLine $line) => new StockMovement(
            warehouseId: $this->warehouse_id,
            materialId: $line->material_id,
            status: StockStatus::from($line->quality),
            qtyKg: (float) $line->returned_kg,
            type: $line->offsetsUsage() ? MovementType::Return : MovementType::Receipt,
            refTable: 'trx_production_return_lines',
            refLineId: $line->id,
            divisionId: $line->offsetsUsage() ? $this->division_id : null,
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
            throw new StockException('Retur produksi belum punya baris bahan.');
        }

        if ($lines->contains(fn (ProductionReturnLine $line) => (float) $line->returned_kg <= 0)) {
            throw new StockException('Berat retur harus lebih dari 0.');
        }

        if ($this->division_id !== null && $this->division()->value('warehouse_id') !== $this->warehouse_id) {
            throw new StockException('Divisi tidak termasuk gudang ini.');
        }
    }
}
