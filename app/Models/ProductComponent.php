<?php

namespace App\Models;

use App\Enums\ProductComponentType;
use App\Models\Concerns\Audited;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\ProductComponentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('md_product_components')]
#[Fillable(['product_id', 'division_id', 'component', 'material_id', 'pieces_per_unit', 'scrap_pct', 'notes'])]
class ProductComponent extends Model
{
    /** @use HasFactory<ProductComponentFactory> */
    use Audited, HasFactory, TracksAuthor;

    protected function casts(): array
    {
        return [
            'component' => ProductComponentType::class,
            'pieces_per_unit' => 'decimal:2',
            'scrap_pct' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        // Divisi pembuat produk ikut tercatat begitu BOM divisi itu dibuat (docs 03 bagian 4.8).
        static::created(function (self $component): void {
            $component->product->divisions()->syncWithoutDetaching([$component->division_id]);
        });
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** Kebutuhan bahan per unit produk dalam kg (docs 03 bagian 4.9). */
    public function kgPerUnit(): ?float
    {
        $weight = $this->material?->weight_per_piece_kg;

        return $weight === null ? null : round((float) $this->pieces_per_unit * (float) $weight, 4);
    }
}
