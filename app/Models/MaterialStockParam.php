<?php

namespace App\Models;

use App\Enums\MovementClass;
use App\Models\Concerns\Audited;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\MaterialStockParamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('md_material_stock_params')]
#[Fillable(['material_id', 'warehouse_id', 'movement_class', 'buffer_kg', 'order_multiple_kg', 'preferred_supplier_id', 'notes'])]
class MaterialStockParam extends Model
{
    /** @use HasFactory<MaterialStockParamFactory> */
    use Audited, HasFactory, TracksAuthor;

    protected function casts(): array
    {
        return [
            'movement_class' => MovementClass::class,
            'buffer_kg' => 'decimal:2',
            'order_multiple_kg' => 'decimal:2',
        ];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }
}
