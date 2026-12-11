<?php

namespace App\Livewire\Master;

use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;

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
        return ['warehouse', 'warehouses'];
    }

    protected function fields(): array
    {
        return [
            ['name' => 'code', 'label' => 'Kode', 'rules' => $this->uniqueCodeRules(20), 'uppercase' => true, 'hint' => 'Contoh: AA-LOCAL'],
            ['name' => 'name', 'label' => 'Nama', 'rules' => ['required', 'string', 'max:80']],
            [
                'name' => 'warehouse_id', 'label' => 'Gudang utama', 'type' => 'select',
                'rules' => ['required', 'exists:md_warehouses,id'],
                'options' => $this->warehouseOptions(),
                'hint' => 'Gudang bawaan divisi ini, juga dipakai untuk sisa order.',
            ],
            [
                'name' => 'warehouse_ids', 'label' => 'Gudang lain yang dipakai', 'type' => 'checkboxes', 'virtual' => true,
                'rules' => ['nullable', 'array'],
                'options' => $this->warehouseOptions(),
                'hint' => 'Satu divisi boleh memakai beberapa gudang, dan satu gudang boleh dipakai beberapa divisi.',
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
            [
                'label' => 'Gudang',
                'value' => fn (Division $row) => $row->warehouses
                    ->sortBy(fn (Warehouse $warehouse) => [$warehouse->id === $row->warehouse_id ? 0 : 1, $warehouse->code])
                    ->pluck('code')->implode(', '),
            ],
            ['label' => 'Tulisan di PO', 'value' => fn (Division $row) => implode(', ', $row->po_aliases ?? [])],
        ];
    }

    protected function virtualValue(Model $model, array $field): mixed
    {
        return $model->warehouses()->pluck('md_warehouses.id')->map(fn (mixed $id) => (string) $id)->all();
    }

    protected function afterSave(Model $model, array $virtual): void
    {
        /** @var Division $model */
        $chosen = collect($virtual['warehouse_ids'] ?? [])->push($model->warehouse_id)->map(fn (mixed $id) => (int) $id);
        $warehouseIds = Warehouse::query()->whereIn('id', $chosen)->pluck('id')->all();

        $before = $model->warehouses()->orderBy('code')->pluck('code')->all();
        $model->warehouses()->sync($warehouseIds);
        $after = $model->warehouses()->orderBy('code')->pluck('code')->all();

        if ($before !== $after) {
            AuditLog::record('update', $model, ['warehouses' => $before], ['warehouses' => $after]);
        }
    }

    /** @return array<int, string> */
    private function warehouseOptions(): array
    {
        $selected = collect([$this->form['warehouse_id'] ?? null, ...(array) ($this->form['warehouse_ids'] ?? [])])->filter()->map(fn ($id) => (int) $id)->all();

        return Warehouse::query()->where(fn ($query) => $query->active()->orWhereIn('id', $selected))->orderBy('code')->get()
            ->mapWithKeys(fn (Warehouse $warehouse) => [$warehouse->id => "{$warehouse->code} · {$warehouse->name}"])
            ->all();
    }
}
