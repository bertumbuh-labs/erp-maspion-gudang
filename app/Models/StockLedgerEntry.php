<?php

namespace App\Models;

use App\Enums\MovementType;
use App\Enums\StockStatus;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu gerakan di buku stok. Hanya ditulis oleh StockPoster; trigger database menolak ubah dan hapus.
 */
#[Table('trx_stock_ledger')]
#[Unguarded]
class StockLedgerEntry extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'txn_date' => 'date',
            'posted_at' => 'datetime',
            'stock_status' => StockStatus::class,
            'movement_type' => MovementType::class,
            'qty_kg' => 'decimal:3',
            'is_reversal' => 'boolean',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
