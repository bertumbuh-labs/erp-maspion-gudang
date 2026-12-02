<?php

namespace App\Models;

use App\Enums\SupplierType;
use App\Models\Concerns\IsMasterData;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('md_suppliers')]
#[Fillable([
    'code', 'name', 'country', 'type', 'currency', 'contract_prefix', 'lead_time_days',
    'payment_terms', 'parent_supplier_id', 'contact_name', 'contact_email', 'contact_phone',
    'is_active', 'notes',
])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory, IsMasterData;

    protected function casts(): array
    {
        return [
            'type' => SupplierType::class,
            'lead_time_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected function usageRelations(): array
    {
        return ['children', 'stockParams', 'purchaseOrders', 'shipments'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_supplier_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_supplier_id');
    }

    public function stockParams(): HasMany
    {
        return $this->hasMany(MaterialStockParam::class, 'preferred_supplier_id');
    }

    /** Di layar mata uang RMB ditulis untuk kode ISO CNY (docs 05 butir B4). */
    public function currencyLabel(): string
    {
        return $this->currency === 'CNY' ? 'RMB' : $this->currency;
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }
}
