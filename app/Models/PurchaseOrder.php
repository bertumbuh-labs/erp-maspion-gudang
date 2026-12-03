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
 * PO / kontrak ke supplier (docs 04 bagian 3). Tidak mengubah stok. `doc_date` adalah tanggal order.
 */
#[Table('trx_purchase_orders')]
#[Unguarded]
class PurchaseOrder extends Model
{
    use IsDocument;

    public static function documentType(): DocumentType
    {
        return DocumentType::PurchaseOrder;
    }

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'etd_date' => 'date',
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
        return $this->hasMany(PurchaseOrderLine::class, 'po_id')->orderBy('line_no');
    }
}
