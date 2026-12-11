<?php

namespace App\Livewire\Master;

use App\Enums\ProductNameStatus;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductCategory;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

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
        return ['category', 'divisions'];
    }

    protected function searchColumns(): array
    {
        return ['code', 'name'];
    }

    /**
     * Mengetik nama lama ("EKO 36") atau kode barang jadi ("DEKOB36") juga menemukan produknya.
     */
    protected function extendSearch(Builder $query, string $term): void
    {
        $query->orWhereHas('aliases', fn (Builder $alias) => $alias
            ->where('alias_norm', 'like', '%'.addcslashes(ProductAlias::normalize($term), '%_\\').'%')
            ->orWhere('sales_code', 'ilike', '%'.addcslashes($term, '%_\\').'%'));
    }

    protected function rowActionsView(): ?string
    {
        return 'livewire.master.products-actions';
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(30), 'uppercase' => true, 'hint' => 'Contoh: DANDANG-EKONOMI-36'],
            [
                'name' => 'name', 'label' => 'Nama baku', 'uppercase' => true,
                'rules' => [
                    'required', 'string', 'max:120',
                    Rule::unique('md_products', 'name')->ignore($this->editingId)->whereNull('deleted_at'),
                    $this->notAnAliasOfAnotherProduct(),
                ],
                'hint' => 'Jenis + varian + ukuran, huruf besar, tanpa komponen. Contoh: DANDANG EKONOMI 36.',
            ],
            [
                'name' => 'category_id', 'label' => 'Kelompok', 'type' => 'select',
                'rules' => ['required', 'exists:md_product_categories,id'],
                'options' => ProductCategory::query()->where(fn ($query) => $query->active()->orWhere('id', (int) ($this->form['category_id'] ?? 0)))->orderBy('name')->pluck('name', 'id')->all(),
            ],
            ['name' => 'size_label', 'label' => 'Ukuran', 'rules' => ['nullable', 'string', 'max:20'], 'hint' => 'Contoh: 36'],
            [
                'name' => 'name_status', 'label' => 'Status nama', 'type' => 'select', 'default' => ProductNameStatus::Usulan->value,
                'rules' => ['required', Rule::enum(ProductNameStatus::class)],
                'options' => collect(ProductNameStatus::cases())->mapWithKeys(fn (ProductNameStatus $status) => [$status->value => $status->label()])->all(),
            ],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (Product $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (Product $row) => $row->name],
            ['label' => 'Kelompok', 'value' => fn (Product $row) => $row->category?->name],
            ['label' => 'Divisi', 'value' => fn (Product $row) => $row->divisions->sortBy('code')->pluck('code')->implode(', ') ?: null],
            ['label' => 'Ukuran', 'value' => fn (Product $row) => $row->size_label],
            ['label' => 'Status nama', 'value' => fn (Product $row) => $row->name_status->label()],
        ];
    }

    /**
     * Nama yang sudah menjadi alias produk lain ditolak, dengan saran memakai produk yang ada.
     */
    private function notAnAliasOfAnotherProduct(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $existing = ProductAlias::query()
                ->with('product')
                ->where('alias_norm', ProductAlias::normalize((string) $value))
                ->when($this->editingId, fn (Builder $query) => $query->where('product_id', '!=', $this->editingId))
                ->first();

            if ($existing !== null) {
                $fail("Nama ini sudah menjadi nama lama produk {$existing->product->name}. Pakai produk itu lalu tambahkan BOM divisinya.");
            }
        };
    }
}
