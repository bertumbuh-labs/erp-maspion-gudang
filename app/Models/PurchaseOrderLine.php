<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('trx_purchase_order_lines')]
#[Unguarded]
class PurchaseOrderLine extends Model
{
    use Audited;

    protected function casts(): array
    {
        return [
            'ordered_kg' => 'decimal:3',
            'unit_price_per_ton' => 'decimal:4',
            'received_before_golive_kg' => 'decimal:3',
            'closed_short_kg' => 'decimal:3',
            'closed_short_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'po_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** Berat yang sudah diterima lewat penerimaan final (good dan reject, karena barangnya sudah datang). */
    public function receivedKg(): float
    {
        return (float) ReceiptLine::query()
            ->where('po_line_id', $this->id)
            ->whereHas('receipt', fn ($query) => $query->where('status', 'posted'))
            ->sum('received_kg');
    }

    /** Sisa order: dipesan dikurangi penerimaan sebelum go-live, penerimaan, dan sisa yang ditutup. */
    public function openKg(): float
    {
        return (float) $this->ordered_kg - (float) $this->received_before_golive_kg - $this->receivedKg() - (float) $this->closed_short_kg;
    }

    /** Label singkat untuk pilihan baris PO: kontrak, nomor baris, bahan. */
    public function label(): string
    {
        return ($this->purchaseOrder?->contract_no ?? '?').' #'.$this->line_no.' · '.($this->material?->display_name ?? '?');
    }
}
