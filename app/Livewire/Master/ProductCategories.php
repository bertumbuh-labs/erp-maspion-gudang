<?php

namespace App\Livewire\Master;

use App\Models\ProductCategory;

class ProductCategories extends MasterPage
{
    protected function modelClass(): string
    {
        return ProductCategory::class;
    }

    protected function pageTitle(): string
    {
        return 'Kelompok produk';
    }

    protected function singular(): string
    {
        return 'kelompok produk';
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(20), 'uppercase' => true],
            ['name' => 'name', 'label' => 'Nama', 'rules' => ['required', 'string', 'max:80']],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (ProductCategory $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (ProductCategory $row) => $row->name],
        ];
    }
}
