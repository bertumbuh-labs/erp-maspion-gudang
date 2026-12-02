<?php

namespace App\Livewire\Master;

use App\Models\Alloy;
use App\Models\Material;
use App\Support\Fmt;

class Alloys extends MasterPage
{
    protected function modelClass(): string
    {
        return Alloy::class;
    }

    protected function pageTitle(): string
    {
        return 'Alloy';
    }

    protected function singular(): string
    {
        return 'alloy';
    }

    protected function rowActionsView(): ?string
    {
        return 'livewire.master.alloys-actions';
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(10), 'uppercase' => true, 'hint' => 'Contoh: 1100, 3003'],
            ['name' => 'name', 'label' => 'Nama', 'rules' => ['required', 'string', 'max:80']],
            [
                'name' => 'density', 'label' => 'Density (g/cm³)', 'type' => 'number', 'step' => '0.001',
                'rules' => ['required', 'numeric', 'min:1', 'max:10'],
                'hint' => 'Mengubah density tidak mengubah berat bahan yang sudah ada.',
            ],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (Alloy $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (Alloy $row) => $row->name],
            ['label' => 'Density (g/cm³)', 'value' => fn (Alloy $row) => Fmt::number((float) $row->density, 2), 'numeric' => true],
        ];
    }

    /**
     * Hitung ulang berat bahan per alloy dari density sekarang. Hanya administrator.
     */
    public function recalculateWeights(int $id): void
    {
        abort_unless(auth()->user()?->isAdministrator(), 403);

        $updated = Material::recalculateWeights(Alloy::findOrFail($id));

        $this->dispatch('toast', message: "Berat {$updated} bahan dihitung ulang.");
    }
}
