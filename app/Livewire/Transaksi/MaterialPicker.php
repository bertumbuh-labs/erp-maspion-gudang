<?php

namespace App\Livewire\Transaksi;

use App\Models\Material;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Modelable;
use Livewire\Component;

/**
 * Pilihan bahan dengan pencarian ketik: setiap kata harus cocok dengan kode, nama tampilan,
 * atau kode lama. Dipakai di semua baris dokumen transaksi.
 */
class MaterialPicker extends Component
{
    #[Modelable]
    public int|string|null $value = null;

    public string $search = '';

    public bool $open = false;

    public bool $disabled = false;

    public ?string $error = null;

    public function updatedSearch(): void
    {
        $this->open = trim($this->search) !== '';
    }

    public function choose(int $materialId): void
    {
        abort_unless(Material::query()->active()->whereKey($materialId)->exists(), 422);

        $this->value = $materialId;
        $this->search = '';
        $this->open = false;
    }

    public function clear(): void
    {
        $this->value = null;
        $this->search = '';
        $this->open = false;
    }

    public function render()
    {
        $selected = $this->value ? Material::withTrashed()->find((int) $this->value) : null;

        return view('livewire.transaksi.material-picker', [
            'selected' => $selected,
            'results' => $this->open ? $this->results() : collect(),
        ]);
    }

    /**
     * @return Collection<int, Material>
     */
    private function results()
    {
        $tokens = preg_split('/\s+/', trim($this->search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return Material::query()
            ->active()
            ->where(function (Builder $query) use ($tokens): void {
                foreach ($tokens as $token) {
                    $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $token).'%';

                    $query->where(function (Builder $inner) use ($like): void {
                        $inner->where('code', 'ilike', $like)
                            ->orWhere('display_name', 'ilike', $like)
                            ->orWhere('legacy_codes', 'ilike', $like);
                    });
                }
            })
            ->orderBy('code')
            ->limit(12)
            ->get(['id', 'code', 'display_name']);
    }
}
