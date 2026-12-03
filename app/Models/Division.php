<?php

namespace App\Models;

use App\Models\Concerns\IsMasterData;
use Database\Factories\DivisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('md_divisions')]
#[Fillable(['code', 'name', 'warehouse_id', 'po_aliases', 'is_active', 'notes'])]
class Division extends Model
{
    /** @use HasFactory<DivisionFactory> */
    use HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['po_aliases' => 'array', 'is_active' => 'boolean'];
    }

    protected function usageRelations(): array
    {
        return ['machines', 'products', 'issues', 'productionReturns', 'purchaseOrderLines'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'md_product_divisions')
            ->withPivot('is_active')
            ->withTimestamps();
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    public function productionReturns(): HasMany
    {
        return $this->hasMany(ProductionReturn::class);
    }

    public function purchaseOrderLines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }
}
