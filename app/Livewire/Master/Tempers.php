<?php

namespace App\Livewire\Master;

use App\Models\Temper;

class Tempers extends MasterPage
{
    protected function modelClass(): string
    {
        return Temper::class;
    }

    protected function pageTitle(): string
    {
        return 'Temper';
    }

    protected function singular(): string
    {
        return 'temper';
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(10), 'uppercase' => true, 'hint' => 'Contoh: H0, H12, H14'],
            ['name' => 'name', 'label' => 'Nama', 'rules' => ['required', 'string', 'max:40']],
            [
                'name' => 'aliases', 'label' => 'Penulisan lain', 'type' => 'tags',
                'rules' => ['nullable', 'string', 'max:300'],
                'hint' => 'Pisahkan dengan koma. Dikenali saat impor file gudang, contoh: H-0, SF, HO',
            ],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (Temper $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (Temper $row) => $row->name],
            ['label' => 'Penulisan lain', 'value' => fn (Temper $row) => implode(', ', $row->aliases ?? [])],
        ];
    }
}
