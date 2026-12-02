<?php

namespace App\Livewire\Master;

use App\Models\Warehouse;

class Warehouses extends MasterPage
{
    protected function modelClass(): string
    {
        return Warehouse::class;
    }

    protected function pageTitle(): string
    {
        return 'Gudang';
    }

    protected function singular(): string
    {
        return 'gudang';
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(20), 'uppercase' => true, 'hint' => 'Contoh: AA, A3-MKD'],
            ['name' => 'name', 'label' => 'Nama', 'rules' => ['required', 'string', 'max:80']],
            ['name' => 'location', 'label' => 'Lokasi', 'rules' => ['nullable', 'string', 'max:120']],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (Warehouse $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (Warehouse $row) => $row->name],
            ['label' => 'Lokasi', 'value' => fn (Warehouse $row) => $row->location],
        ];
    }
}
