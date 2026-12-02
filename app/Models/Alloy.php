<?php

namespace App\Models;

use App\Models\Concerns\IsMasterData;
use Database\Factories\AlloyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('md_alloys')]
#[Fillable(['code', 'name', 'density', 'is_active', 'notes'])]
class Alloy extends Model
{
    /** @use HasFactory<AlloyFactory> */
    use HasFactory, IsMasterData;

    protected function casts(): array
    {
        return ['density' => 'decimal:3', 'is_active' => 'boolean'];
    }

    protected function usageRelations(): array
    {
        return ['materials'];
    }

    public function materials(): HasMany
    {
        return $this->hasMany(Material::class);
    }
}
