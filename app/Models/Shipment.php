<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Concerns\IsDocument;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kiriman / kontainer (docs 04 bagian 4). Tidak mengubah stok.
 * Satu kiriman bisa berisi beberapa kontrak dan beberapa gudang, jadi gudang ada di baris.
 */
#[Table('trx_shipments')]
#[Unguarded]
class Shipment extends Model
{
    use IsDocument;

    public static function documentType(): DocumentType
    {
        return DocumentType::Shipment;
    }

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'etd_date' => 'date',
            'eta_date' => 'date',
            'arrival_date' => 'date',
            'status' => DocumentStatus::class,
            'mcp_draft' => 'boolean',
            'posted_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ShipmentLine::class);
    }

    /**
     * Status perjalanan, dihitung dari tanggal dan penerimaan (docs 04 bagian 4).
     */
    public function transitStatus(): string
    {
        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get();

        if ($lines->isNotEmpty() && $lines->every(fn (ShipmentLine $line) => $line->isFullyReceived())) {
            return 'received';
        }

        if ($this->arrival_date !== null) {
            return 'arrived';
        }

        if ($this->etd_date !== null && $this->etd_date->lte(today())) {
            return 'in_transit';
        }

        return 'planned';
    }

    public static function transitLabel(string $status): string
    {
        return [
            'planned' => 'Direncanakan',
            'in_transit' => 'Dalam perjalanan',
            'arrived' => 'Tiba',
            'received' => 'Diterima',
        ][$status] ?? $status;
    }
}
