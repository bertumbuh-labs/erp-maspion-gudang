<?php

namespace App\Models;

use App\Models\Concerns\IsMasterData;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('md_products')]
#[Fillable(['code', 'name', 'category_id', 'division_id', 'size_label', 'sku_sales', 'is_active', 'notes'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, IsMasterData;

    protected function usageRelations(): array
    {
        return ['issueLines'];
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function components(): HasMany
    {
        return $this->hasMany(ProductComponent::class);
    }

    public function issueLines(): HasMany
    {
        return $this->hasMany(IssueLine::class);
    }
}
