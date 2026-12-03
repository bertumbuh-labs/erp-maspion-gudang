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
 * Pindah bahan antar gudang (docs 04 bagian 7). Dibuat dan difinalkan oleh user gudang asal.
 * Menulis dua gerakan dan tidak dihitung sebagai pemakaian.
 */
#[Table('trx_transfers')]
#[Unguarded]
class Transfer extends Model implements MovesStock
{
    use IsDocument;

    public static function documentType(): DocumentType
    {
        return DocumentType::Transfer;
    }

    public function accessWarehouseId(): ?int
    {
        return $this->from_warehouse_id;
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

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TransferLine::class);
    }

    public function stockMovements(): Collection
    {
        return $this->lines->flatMap(function (TransferLine $line): array {
            $status = StockStatus::from($line->stock_status);
            $qty = (float) $line->qty_kg;

            return [
                new StockMovement($this->from_warehouse_id, $line->material_id, $status, -$qty, MovementType::TransferOut, 'trx_transfer_lines', $line->id),
                new StockMovement($this->to_warehouse_id, $line->material_id, $status, $qty, MovementType::TransferIn, 'trx_transfer_lines', $line->id),
            ];
        });
    }

    public function warehouseIds(): array
    {
        return [$this->from_warehouse_id, $this->to_warehouse_id];
    }

    public function assertPostable(): void
    {
        if ($this->from_warehouse_id === $this->to_warehouse_id) {
            throw new StockException('Gudang asal dan tujuan harus berbeda.');
        }

        $lines = $this->lines()->get();

        if ($lines->isEmpty()) {
            throw new StockException('Transfer belum punya baris bahan.');
        }

        if ($lines->contains(fn (TransferLine $line) => (float) $line->qty_kg <= 0)) {
            throw new StockException('Berat transfer harus lebih dari 0.');
        }
    }
}
