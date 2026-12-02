<?php

namespace App\Models;

use App\Models\Concerns\IsMasterData;
use Database\Factories\TemperFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Table('md_tempers')]
#[Fillable(['code', 'name', 'aliases', 'is_active', 'notes'])]
class Temper extends Model
{
    /** @use HasFactory<TemperFactory> */
    use HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['aliases' => 'array', 'is_active' => 'boolean'];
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
     * Cari temper dari penulisan di file gudang, misalnya "H-O", "SF", atau "H14/IMP".
     * Akhiran asal bahan (/IMP, /AL) bukan bagian temper dan dibuang dulu.
     */
    public static function resolve(string $written): ?self
    {
        $needle = self::normalize($written);

        return static::query()->active()->get()->first(
            fn (self $temper) => self::normalize($temper->code) === $needle
                || collect($temper->aliases)->contains(fn (string $alias) => self::normalize($alias) === $needle)
        );
    }

    private static function normalize(string $value): string
    {
        $value = Str::before($value, '/');

        return Str::upper(trim($value));
    }
}
