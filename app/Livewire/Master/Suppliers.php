<?php

namespace App\Livewire\Master;

use App\Enums\SupplierType;
use App\Models\Supplier;

class Suppliers extends MasterPage
{
    protected function modelClass(): string
    {
        return Supplier::class;
    }

    protected function pageTitle(): string
    {
        return 'Supplier';
    }

    protected function singular(): string
    {
        return 'supplier';
    }

    protected function relations(): array
    {
        return ['parent'];
    }

    protected function searchColumns(): array
    {
        return ['code', 'name', 'contract_prefix'];
    }

    protected function fields(): array
    {
        $parents = Supplier::query()
            ->where(fn ($query) => $query->active()->orWhere('id', (int) ($this->form['parent_supplier_id'] ?? 0)))
            ->when($this->editingId, fn ($query) => $query->whereKeyNot($this->editingId))
            ->orderBy('code')->pluck('code', 'id')->all();

        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(20), 'uppercase' => true],
            ['name' => 'name', 'label' => 'Nama resmi', 'rules' => ['required', 'string', 'max:120']],
            ['name' => 'country', 'label' => 'Negara (2 huruf)', 'rules' => ['required', 'string', 'size:2'], 'uppercase' => true, 'hint' => 'CN, ID'],
            [
                'name' => 'type', 'label' => 'Jenis', 'type' => 'select',
                'rules' => ['required', 'in:'.implode(',', array_column(SupplierType::cases(), 'value'))],
                'options' => collect(SupplierType::cases())->mapWithKeys(fn (SupplierType $t) => [$t->value => $t->label()])->all(),
            ],
            [
                'name' => 'currency', 'label' => 'Mata uang', 'type' => 'select',
                'rules' => ['required', 'in:USD,CNY,IDR'],
                'options' => ['USD' => 'USD', 'CNY' => 'CNY (RMB)', 'IDR' => 'IDR'],
            ],
            ['name' => 'contract_prefix', 'label' => 'Awalan nomor kontrak', 'rules' => ['nullable', 'string', 'max:10'], 'uppercase' => true, 'hint' => 'Contoh: SLPT, CM46'],
            ['name' => 'lead_time_days', 'label' => 'Lead time (hari)', 'type' => 'number', 'rules' => ['nullable', 'integer', 'min:1', 'max:1000'], 'hint' => 'Kosong = pakai lead time default (90 hari)'],
            ['name' => 'payment_terms', 'label' => 'Syarat pembayaran', 'rules' => ['nullable', 'string', 'max:80']],
            ['name' => 'parent_supplier_id', 'label' => 'Di bawah supplier', 'type' => 'select', 'rules' => ['nullable', 'exists:md_suppliers,id'], 'options' => $parents, 'placeholder' => 'Tidak ada'],
            ['name' => 'contact_name', 'label' => 'Nama kontak', 'rules' => ['nullable', 'string', 'max:80']],
            ['name' => 'contact_email', 'label' => 'Email kontak', 'rules' => ['nullable', 'email', 'max:120']],
            ['name' => 'contact_phone', 'label' => 'Telepon kontak', 'rules' => ['nullable', 'string', 'max:40']],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function columns(): array
    {
        return [
            ['label' => 'Kode', 'value' => fn (Supplier $row) => $row->code],
            ['label' => 'Nama', 'value' => fn (Supplier $row) => $row->name],
            ['label' => 'Jenis', 'value' => fn (Supplier $row) => $row->type->label()],
            ['label' => 'Mata uang', 'value' => fn (Supplier $row) => $row->currencyLabel()],
            ['label' => 'Awalan kontrak', 'value' => fn (Supplier $row) => $row->contract_prefix],
            ['label' => 'Lead time', 'value' => fn (Supplier $row) => $row->lead_time_days ? $row->lead_time_days.' hari' : 'Default', 'numeric' => true],
            ['label' => 'Di bawah', 'value' => fn (Supplier $row) => $row->parent?->code],
        ];
    }
}
