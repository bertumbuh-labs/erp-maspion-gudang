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
 * Konversi bahan, misalnya plong circle 0,4 × 295 menjadi 0,4 × 285 (potong pinggir).
 * Satu bahan asal menjadi satu atau beberapa bahan hasil di gudang yang sama. Selisih berat
 * asal dan hasil adalah afalan, disimpan di `scrap_kg`. Konversi tidak dihitung sebagai pemakaian.
 */
#[Table('trx_conversions')]
#[Unguarded]
class Conversion extends Model implements MovesStock
{
    use IsDocument;

    /** Toleransi pembulatan timbangan (kg), sama dengan batas gerakan terkecil di buku stok. */
    private const TOLERANCE_KG = 0.0005;

    public static function documentType(): DocumentType
    {
        return DocumentType::Conversion;
    }

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'status' => DocumentStatus::class,
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
            'source_kg' => 'decimal:3',
            'scrap_kg' => 'decimal:3',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function sourceMaterial(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'source_material_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ConversionLine::class);
    }

    /** Hitung afalan dari berat asal dikurangi jumlah berat hasil, lalu simpan. */
    public function recalculateScrap(): void
    {
        $scrap = round((float) $this->source_kg - (float) $this->lines()->sum('result_kg'), 3);

        $this->forceFill(['scrap_kg' => max($scrap, 0)])->save();
    }

    public function stockMovements(): Collection
    {
        $status = StockStatus::from($this->stock_status);

        $source = new StockMovement($this->warehouse_id, $this->source_material_id, $status, -(float) $this->source_kg, MovementType::ConversionOut, 'trx_conversions', $this->id);

        return $this->lines
            ->map(fn (ConversionLine $line) => new StockMovement($this->warehouse_id, $line->material_id, $status, (float) $line->result_kg, MovementType::ConversionIn, 'trx_conversion_lines', $line->id))
            ->prepend($source);
    }

    public function warehouseIds(): array
    {
        return [$this->warehouse_id];
    }

    public function assertPostable(): void
    {
        $lines = $this->lines()->get();

        if ($lines->isEmpty()) {
            throw new StockException('Konversi belum punya bahan hasil.');
        }

        if ((float) $this->source_kg <= 0) {
            throw new StockException('Berat bahan asal harus lebih dari 0.');
        }

        if ($lines->contains(fn (ConversionLine $line) => (float) $line->result_kg <= 0)) {
            throw new StockException('Berat setiap bahan hasil harus lebih dari 0.');
        }

        if ($lines->contains(fn (ConversionLine $line) => $line->material_id === $this->source_material_id)) {
            throw new StockException('Bahan hasil tidak boleh sama dengan bahan asal.');
        }

        if ($lines->pluck('material_id')->duplicates()->isNotEmpty()) {
            throw new StockException('Satu bahan hasil hanya boleh muncul satu kali. Gabungkan beratnya dalam satu baris.');
        }

        if ((float) $lines->sum('result_kg') - (float) $this->source_kg > self::TOLERANCE_KG) {
            throw new StockException('Jumlah berat hasil tidak boleh melebihi berat bahan asal.');
        }
    }
}
