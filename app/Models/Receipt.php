<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MovementType;
use App\Enums\ReceiptSource;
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
 * Penerimaan di gudang (docs 04 bagian 5). Dibuat per gudang.
 */
#[Table('trx_receipts')]
#[Unguarded]
class Receipt extends Model implements MovesStock
{
    use IsDocument;

    public static function documentType(): DocumentType
    {
        return DocumentType::Receipt;
    }

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'source' => ReceiptSource::class,
            'status' => DocumentStatus::class,
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class);
    }

    public function stockMovements(): Collection
    {
        return $this->lines->map(fn (ReceiptLine $line) => new StockMovement(
            warehouseId: $this->warehouse_id,
            materialId: $line->material_id,
            status: StockStatus::from($line->quality),
            qtyKg: (float) $line->received_kg,
            type: MovementType::Receipt,
            refTable: 'trx_receipt_lines',
            refLineId: $line->id,
        ));
    }

    public function warehouseIds(): array
    {
        return [$this->warehouse_id];
    }

    public function assertPostable(): void
    {
        $lines = $this->lines()->with(['poLine', 'shipmentLine'])->get();

        if ($lines->isEmpty()) {
            throw new StockException('Penerimaan belum punya baris barang.');
        }

        if ($this->source->needsSupplier() && $this->supplier_id === null) {
            throw new StockException('Supplier wajib diisi untuk penerimaan dari supplier.');
        }

        if ($this->source === ReceiptSource::ImportShipment && $this->shipment_id === null) {
            throw new StockException('Kiriman wajib diisi untuk penerimaan kiriman impor.');
        }

        foreach ($lines as $line) {
            if ((float) $line->received_kg <= 0) {
                throw new StockException('Berat diterima harus lebih dari 0.');
            }

            if ($line->shipmentLine && $line->shipmentLine->warehouse_id !== $this->warehouse_id) {
                throw new StockException('Gudang baris kiriman harus sama dengan gudang penerimaan.');
            }

            foreach ([$line->poLine, $line->shipmentLine] as $reference) {
                if ($reference && $reference->material_id !== $line->material_id) {
                    throw new StockException('Bahan pada baris penerimaan harus sama dengan bahan di baris PO atau kiriman yang dipilih.');
                }
            }
        }
    }
}
