<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\ProductAliasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nama lama dan kode barang jadi sebuah produk per divisi (docs 03 bagian 4.10).
 */
#[Table('md_product_aliases')]
#[Fillable(['product_id', 'alias', 'division_id', 'alias_type', 'sales_code', 'source'])]
class ProductAlias extends Model
{
    /** @use HasFactory<ProductAliasFactory> */
    use Audited, HasFactory, TracksAuthor;

    protected static function booted(): void
    {
        static::saving(function (self $alias): void {
            $alias->alias_norm = self::normalize($alias->alias);
        });
    }

    /**
     * Huruf besar, tanpa titik, spasi ganda dirapatkan. Dipakai untuk mencari dan mencegah alias kembar.
     */
    public static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', str_replace('.', '', mb_strtoupper($text))));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }
}
