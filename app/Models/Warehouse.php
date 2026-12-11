<?php

namespace App\Models;

use App\Models\Concerns\IsMasterData;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('md_warehouses')]
#[Fillable(['code', 'name', 'location', 'is_active', 'notes'])]
class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected function usageRelations(): array
    {
        return ['users', 'divisions', 'stockParams', 'receipts', 'issues', 'conversions', 'productionReturns', 'adjustments', 'transfersOut', 'transfersIn', 'ledgerEntries'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Divisi yang memakai gudang ini (banyak ke banyak). */
    public function divisions(): BelongsToMany
    {
        return $this->belongsToMany(Division::class, 'md_division_warehouse')->withTimestamps();
    }

    public function stockParams(): HasMany
    {
        return $this->hasMany(MaterialStockParam::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(Adjustment::class);
    }

    public function productionReturns(): HasMany
    {
        return $this->hasMany(ProductionReturn::class);
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(Conversion::class);
    }

    public function transfersOut(): HasMany
    {
        return $this->hasMany(Transfer::class, 'from_warehouse_id');
    }

    public function transfersIn(): HasMany
    {
        return $this->hasMany(Transfer::class, 'to_warehouse_id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(StockLedgerEntry::class);
    }
}
