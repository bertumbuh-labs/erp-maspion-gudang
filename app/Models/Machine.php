<?php

namespace App\Models;

use App\Models\Concerns\IsMasterData;
use Database\Factories\MachineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('md_machines')]
#[Fillable(['code', 'name', 'division_id', 'is_active', 'notes'])]
class Machine extends Model
{
    /** @use HasFactory<MachineFactory> */
    use HasFactory, IsMasterData;

    protected function usageRelations(): array
    {
        return ['issueLines'];
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function issueLines(): HasMany
    {
        return $this->hasMany(IssueLine::class);
    }
}
