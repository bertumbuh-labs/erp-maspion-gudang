<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Perilaku bersama master data `md_`: soft delete, penanda author, dan aturan hapus.
 *
 * Master yang sudah dipakai tidak boleh dihapus, hanya dinonaktifkan (docs 03 bagian 3).
 */
trait IsMasterData
{
    use Audited, SoftDeletes, TracksAuthor;

    /**
     * Relasi yang menandakan master ini sudah dipakai, dicek berdasarkan ada tidaknya baris.
     *
     * @return list<string>
     */
    protected function usageRelations(): array
    {
        return [];
    }

    public function isInUse(): bool
    {
        foreach ($this->usageRelations() as $relation) {
            $query = $this->{$relation}();

            if (in_array(SoftDeletes::class, class_uses_recursive($query->getRelated()), true)) {
                $query->withTrashed();
            }

            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }
}
