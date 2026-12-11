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

    protected static function booted(): void
    {
        static::saved(function (Division $division): void {
            if ($division->warehouse_id !== null) {
                $division->warehouses()->syncWithoutDetaching([$division->warehouse_id]);
            }
        });
    }

    protected function casts(): array
    {
        return ['po_aliases' => 'array', 'is_active' => 'boolean'];
    }

    protected function usageRelations(): array
    {
        return ['machines', 'products', 'issues', 'productionReturns', 'purchaseOrderLines'];
    }

    /** Gudang utama divisi. */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** Semua gudang yang dipakai divisi ini, termasuk gudang utama. */
    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'md_division_warehouse')->withTimestamps();
    }

    public function usesWarehouse(int $warehouseId): bool
    {
        return $this->warehouses()->whereKey($warehouseId)->exists();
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
