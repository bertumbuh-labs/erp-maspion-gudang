<?php

namespace App\Models;

use App\Enums\StockStatus;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('trx_production_return_lines')]
#[Unguarded]
class ProductionReturnLine extends Model
{
    use Audited;

    protected function casts(): array
    {
        return ['returned_kg' => 'decimal:3'];
    }

    public function productionReturn(): BelongsTo
    {
        return $this->belongsTo(ProductionReturn::class);
    }

    public function issuedMaterial(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'issued_material_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** Bahan kembali sama dengan yang dikeluarkan dan baik: pemakaian berkurang. */
    public function offsetsUsage(): bool
    {
        return $this->issued_material_id === $this->material_id && $this->quality === StockStatus::Good->value;
    }
}
