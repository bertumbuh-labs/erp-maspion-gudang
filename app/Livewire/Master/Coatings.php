<?php

namespace App\Livewire\Master;

use App\Models\Coating;
use Illuminate\Database\Eloquent\Model;

class Coatings extends MasterPage
{
    protected function modelClass(): string
    {
        return Coating::class;
    }

    protected function pageTitle(): string
    {
        return 'Coating';
    }

    protected function singular(): string
    {
        return 'coating';
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(20), 'uppercase' => true, 'hint' => 'Dipakai di akhir kode bahan, contoh: VIOLET, HIJAU, PINK, BIRU'],
            ['name' => 'name', 'label' => 'Nama', 'rules' => ['required', 'string', 'max:40'], 'hint' => 'Dipakai di akhir nama bahan, contoh: Violet'],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (Coating $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (Coating $row) => $row->name.($row->is_plain ? ' (bawaan, tanpa coating)' : '')],
            ['label' => 'Jumlah bahan', 'value' => fn (Coating $row) => $row->materials()->count()],
        ];
    }

    /**
     * Kode dan nama bahan memuat coating, jadi ikut diperbarui bila coating diubah.
     */
    protected function afterSave(Model $model, array $virtual): void
    {
        $model->materials()->each(fn (Model $material) => $material->save());
    }

    public function toggleActive(int $id): void
    {
        if ($this->isPlain($id)) {
            $this->dispatch('toast', message: 'Plain adalah bawaan semua bahan, tidak bisa dinonaktifkan.', kind: 'error');

            return;
        }

        parent::toggleActive($id);
    }

    public function delete(int $id): void
    {
        if ($this->isPlain($id)) {
            $this->dispatch('toast', message: 'Plain adalah bawaan semua bahan, tidak bisa dihapus.', kind: 'error');

            return;
        }

        parent::delete($id);
    }

    private function isPlain(int $id): bool
    {
        return Coating::query()->whereKey($id)->where('is_plain', true)->exists();
    }
}
