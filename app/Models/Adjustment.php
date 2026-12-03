<?php

namespace App\Models;

use App\Enums\AdjustmentType;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Models\Concerns\IsDocument;
use App\Services\Stock\StockBalance;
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
 * Opname dan koreksi (docs 04 bagian 8). Hanya super user dan administrator yang memfinalkan.
 * `system_kg` dihitung ulang saat finalisasi, bukan saat dokumen dibuat.
 */
#[Table('trx_adjustments')]
#[Unguarded]
class Adjustment extends Model implements MovesStock
{
    use IsDocument;

    public static function documentType(): DocumentType
    {
        return DocumentType::Adjustment;
    }

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'type' => AdjustmentType::class,
            'status' => DocumentStatus::class,
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AdjustmentLine::class);
    }

    /**
     * Hitung ulang stok sistem dan selisih untuk setiap baris pada tanggal dokumen.
     * Dipanggil oleh StockPoster di dalam transaksi finalisasi, setelah kunci diambil.
     */
    public function prepareForPosting(StockBalance $balance): void
    {
        foreach ($this->lines()->get() as $line) {
            $status = StockStatus::from($line->stock_status);
            $system = $balance->balanceAt($this->warehouse_id, $line->material_id, $status, $this->doc_date);

            $line->system_kg = $system;

            if ($this->type->usesCount()) {
                $line->adjust_kg = round((float) $line->counted_kg - $system, 3);
            }

            $line->save();
        }

        $this->load('lines');
    }

    public function stockMovements(): Collection
    {
        return $this->lines->flatMap(function (AdjustmentLine $line): array {
            $status = StockStatus::from($line->stock_status);
            $amount = (float) $line->adjust_kg;

            if ($this->type === AdjustmentType::Reclass) {
                $target = StockStatus::from($line->to_stock_status ?? $line->stock_status);

                return [
                    $this->movement($line, $status, -abs($amount)),
                    $this->movement($line, $target, abs($amount)),
                ];
            }

            if ($this->type === AdjustmentType::Scrap) {
                $amount = -abs($amount);
            }

            return [$this->movement($line, $status, $amount)];
        });
    }

    private function movement(AdjustmentLine $line, StockStatus $status, float $qty): StockMovement
    {
        return new StockMovement($this->warehouse_id, $line->material_id, $status, $qty, MovementType::Adjustment, 'trx_adjustment_lines', $line->id);
    }

    public function warehouseIds(): array
    {
        return [$this->warehouse_id];
    }

    public function assertPostable(): void
    {
        $lines = $this->lines()->get();

        if ($lines->isEmpty()) {
            throw new StockException('Dokumen belum punya baris bahan.');
        }

        foreach ($lines as $line) {
            if ($this->type->usesCount() && $line->counted_kg === null) {
                throw new StockException('Hasil hitung fisik wajib diisi untuk setiap baris.');
            }

            if (! $this->type->usesCount() && ($line->adjust_kg === null || (float) $line->adjust_kg === 0.0)) {
                throw new StockException('Jumlah penyesuaian wajib diisi dan tidak boleh 0.');
            }

            if ($this->type->needsReason() && blank($line->reason)) {
                throw new StockException('Alasan wajib diisi untuk koreksi dan afalan.');
            }

            if ($this->type === AdjustmentType::Reclass && ($line->to_stock_status === null || $line->to_stock_status === $line->stock_status)) {
                throw new StockException('Status tujuan harus berbeda dari status asal.');
            }

            if ($this->type === AdjustmentType::Scrap && (float) $line->adjust_kg < 0) {
                throw new StockException('Isi jumlah afalan sebagai angka positif.');
            }
        }

        if ($this->type === AdjustmentType::Opening) {
            $this->assertOpeningAllowed();
        }
    }

    private function assertOpeningAllowed(): void
    {
        $otherOpening = self::query()
            ->where('warehouse_id', $this->warehouse_id)
            ->where('type', AdjustmentType::Opening->value)
            ->where('status', DocumentStatus::Posted->value)
            ->whereKeyNot($this->getKey())
            ->exists();

        if ($otherOpening) {
            throw new StockException('Gudang ini sudah punya saldo awal yang final. Hanya satu saldo awal per gudang.');
        }

        $openingDocNumbers = self::query()
            ->where('warehouse_id', $this->warehouse_id)
            ->where('type', AdjustmentType::Opening->value)
            ->pluck('doc_no');

        $hasMovement = StockLedgerEntry::query()
            ->where('warehouse_id', $this->warehouse_id)
            ->whereNotIn('ref_doc_no', $openingDocNumbers)
            ->exists();

        if ($hasMovement) {
            throw new StockException('Saldo awal hanya boleh difinalkan sebelum ada gerakan stok lain di gudang ini.');
        }
    }
}
