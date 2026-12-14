<?php

namespace App\Models;

use App\Models\Concerns\IsMasterData;
use Database\Factories\CoatingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lapisan warna bahan (Violet, Hijau, Pink, Biru, dan seterusnya). Coating bagian dari identitas
 * bahan: circle berukuran sama dengan warna berbeda adalah bahan berbeda dengan stok terpisah.
 *
 * Coating Plain berarti tanpa coating. Ia bawaan semua bahan, tidak pernah muncul di kode atau nama
 * bahan, dan tidak boleh dihapus atau dinonaktifkan.
 */
#[Table('md_coatings')]
#[Fillable(['code', 'name', 'is_active', 'notes'])]
class Coating extends Model
{
    /** @use HasFactory<CoatingFactory> */
    use HasFactory, IsMasterData;

    public const PLAIN_CODE = 'PLAIN';

    protected function casts(): array
    {
        return ['is_plain' => 'boolean', 'is_active' => 'boolean'];
    }

    protected function usageRelations(): array
    {
        return ['materials'];
    }

    public function materials(): HasMany
    {
        return $this->hasMany(Material::class);
    }

    /**
     * Coating Plain. Dibuat bila belum ada, misalnya setelah master direset.
     */
    public static function plain(): self
    {
        $plain = static::withTrashed()->where('is_plain', true)->first();

        if ($plain === null) {
            $plain = new static(['code' => self::PLAIN_CODE, 'name' => 'Plain', 'is_active' => true]);
            $plain->is_plain = true;
            $plain->save();
        } elseif ($plain->trashed()) {
            $plain->restore();
        }

        if (! $plain->is_active) {
            $plain->update(['is_active' => true]);
        }

        return $plain;
    }

    public static function plainId(): int
    {
        return self::plain()->id;
    }
}
