<?php

namespace App\Models;

use App\Enums\ProductNameStatus;
use App\Models\Concerns\IsMasterData;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('md_products')]
#[Fillable(['code', 'name', 'category_id', 'size_label', 'name_status', 'is_active', 'notes'])]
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
        return [
            'is_active' => 'boolean',
            'name_status' => ProductNameStatus::class,
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * Divisi yang membuat produk ini. Diisi otomatis saat BOM sebuah divisi dibuat.
     */
    public function divisions(): BelongsToMany
    {
        return $this->belongsToMany(Division::class, 'md_product_divisions')
            ->withPivot('is_active')
            ->withTimestamps();
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(ProductAlias::class);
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
