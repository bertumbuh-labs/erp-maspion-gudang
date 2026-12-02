<?php

namespace App\Livewire\Master;

use App\Models\Division;
use App\Models\Product;
use App\Models\ProductCategory;

class Products extends MasterPage
{
    protected function modelClass(): string
    {
        return Product::class;
    }

    protected function pageTitle(): string
    {
        return 'Produk';
    }

    protected function singular(): string
    {
        return 'produk';
    }

    protected function relations(): array
    {
        return ['category', 'division'];
    }

    protected function searchColumns(): array
    {
        return ['code', 'name', 'sku_sales'];
    }

    protected function rowActionsView(): ?string
    {
        return 'livewire.master.products-actions';
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(30), 'uppercase' => true, 'hint' => 'Contoh: PC-EKO-50'],
            ['name' => 'name', 'label' => 'Nama', 'rules' => ['required', 'string', 'max:120']],
            [
                'name' => 'category_id', 'label' => 'Kelompok', 'type' => 'select',
                'rules' => ['required', 'exists:md_product_categories,id'],
                'options' => ProductCategory::active()->orderBy('name')->pluck('name', 'id')->all(),
            ],
            [
                'name' => 'division_id', 'label' => 'Divisi pemilik', 'type' => 'select',
                'rules' => ['required', 'exists:md_divisions,id'],
                'options' => Division::active()->orderBy('code')->pluck('code', 'id')->all(),
                'hint' => 'Produk yang sama di divisi lain dibuat sebagai produk terpisah.',
            ],
            ['name' => 'size_label', 'label' => 'Ukuran', 'rules' => ['nullable', 'string', 'max:20'], 'hint' => 'Contoh: 50 cm'],
            ['name' => 'sku_sales', 'label' => 'Kode di sistem penjualan', 'rules' => ['nullable', 'string', 'max:30']],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (Product $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (Product $row) => $row->name],
            ['label' => 'Kelompok', 'value' => fn (Product $row) => $row->category?->name],
            ['label' => 'Divisi', 'value' => fn (Product $row) => $row->division?->code],
            ['label' => 'Ukuran', 'value' => fn (Product $row) => $row->size_label],
        ];
    }
}
