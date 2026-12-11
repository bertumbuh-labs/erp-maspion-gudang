<?php

namespace App\Livewire\Master;

use App\Models\Division;
use App\Models\Machine;

class Machines extends MasterPage
{
    protected function modelClass(): string
    {
        return Machine::class;
    }

    protected function pageTitle(): string
    {
        return 'Mesin';
    }

    protected function singular(): string
    {
        return 'mesin';
    }

    protected function relations(): array
    {
        return ['division'];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(20), 'uppercase' => true, 'hint' => 'Contoh: AA-PRESS'],
            ['name' => 'name', 'label' => 'Nama', 'rules' => ['required', 'string', 'max:80']],
            [
                'name' => 'division_id', 'label' => 'Divisi', 'type' => 'select',
                'rules' => ['required', 'exists:md_divisions,id'],
                'options' => Division::query()->where(fn ($query) => $query->active()->orWhere('id', (int) ($this->form['division_id'] ?? 0)))->orderBy('code')->pluck('code', 'id')->all(),
            ],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (Machine $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (Machine $row) => $row->name],
            ['label' => 'Divisi', 'value' => fn (Machine $row) => $row->division?->code],
        ];
    }
}
