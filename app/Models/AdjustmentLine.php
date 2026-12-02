<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('trx_adjustment_lines')]
#[Unguarded]
class AdjustmentLine extends Model
{
    use Audited;

    protected function casts(): array
    {
        return [
            'system_kg' => 'decimal:3',
            'counted_kg' => 'decimal:3',
            'adjust_kg' => 'decimal:3',
        ];
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(Adjustment::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
