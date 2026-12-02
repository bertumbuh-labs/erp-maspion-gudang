<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('trx_shipment_lines')]
#[Unguarded]
class ShipmentLine extends Model
{
    use Audited;

    protected function casts(): array
    {
        return ['packing_list_kg' => 'decimal:3'];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function poLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class, 'po_line_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function receiptLines(): HasMany
    {
        return $this->hasMany(ReceiptLine::class);
    }

    /** Berat yang sudah diterima lewat penerimaan posted (good dan reject). */
    public function receivedKg(): float
    {
        return (float) $this->receiptLines()
            ->whereHas('receipt', fn ($query) => $query->where('status', 'posted'))
            ->sum('received_kg');
    }

    public function isFullyReceived(): bool
    {
        return $this->receivedKg() >= (float) $this->packing_list_kg - 0.0005;
    }
}
