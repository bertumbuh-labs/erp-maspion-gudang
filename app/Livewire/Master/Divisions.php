<?php

namespace App\Livewire\Master;

use App\Models\Division;
use App\Models\Warehouse;

class Divisions extends MasterPage
{
    protected function modelClass(): string
    {
        return Division::class;
    }

    protected function pageTitle(): string
    {
        return 'Divisi';
    }

    protected function singular(): string
    {
        return 'divisi';
    }

    protected function relations(): array
    {
        return ['warehouse'];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(20), 'uppercase' => true, 'hint' => 'Contoh: AA-LOCAL'],
            ['name' => 'name', 'label' => 'Nama', 'rules' => ['required', 'string', 'max:80']],
            [
                'name' => 'warehouse_id', 'label' => 'Gudang', 'type' => 'select',
                'rules' => ['required', 'exists:md_warehouses,id'],
                'options' => Warehouse::active()->orderBy('code')->get()->mapWithKeys(fn (Warehouse $w) => [$w->id => "{$w->code} · {$w->name}"])->all(),
            ],
            [
                'name' => 'po_aliases', 'label' => 'Tulisan di kolom PO', 'type' => 'tags',
                'rules' => ['nullable', 'string', 'max:300'],
                'hint' => 'Pisahkan dengan koma. Dipakai saat impor file supplier, contoh: AA LOCAL',
            ],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (Division $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (Division $row) => $row->name],
            ['label' => 'Gudang', 'value' => fn (Division $row) => $row->warehouse?->code],
            ['label' => 'Tulisan di PO', 'value' => fn (Division $row) => implode(', ', $row->po_aliases ?? [])],
        ];
    }
}
