<?php

namespace App\Livewire\Transaksi;

use App\Enums\AdjustmentType;
use App\Enums\StockStatus;
use App\Livewire\Concerns\OffersFinalExports;
use App\Models\Adjustment;
use App\Services\Stock\StockBalance;
use Illuminate\Support\Carbon;

/**
 * Saldo awal, opname, koreksi, afalan, dan pindah status (docs 04 bagian 8).
 * Semua user boleh membuat draft; hanya super user dan administrator yang memfinalkan.
 */
class AdjustmentForm extends DocumentForm
{
    use OffersFinalExports;

    protected function modelClass(): string
    {
        return Adjustment::class;
    }

    protected function title(): string
    {
        return 'Opname & koreksi';
    }

    protected function routePrefix(): string
    {
        return 'trx.adjustments';
    }

    protected function canPostPermission(): string
    {
        return 'adjustment.post';
    }

    protected function defaultHeader(): array
    {
        return ['doc_date' => today()->toDateString(), 'warehouse_id' => $this->defaultWarehouseId(), 'type' => 'stock_count'];
    }

    protected function defaultLine(): array
    {
        return ['stock_status' => 'good'];
    }

    protected function headerFields(): array
    {
        return [
            ['name' => 'doc_date', 'label' => 'Tanggal', 'type' => 'date', 'rules' => ['required', 'date']],
            ['name' => 'warehouse_id', 'label' => 'Gudang', 'type' => 'select', 'rules' => ['required', 'exists:md_warehouses,id'],
                'options' => fn (self $form) => $form->warehouseOptions((int) ($form->header['warehouse_id'] ?? 0))],
            ['name' => 'type', 'label' => 'Jenis', 'type' => 'select', 'lockedWhenSaved' => true, 'rules' => ['required', 'in:'.implode(',', array_column(AdjustmentType::cases(), 'value'))],
                'options' => collect(AdjustmentType::cases())->mapWithKeys(fn (AdjustmentType $type) => [$type->value => $type->label()])->all()],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function lineFields(): array
    {
        $statuses = collect(StockStatus::cases())->mapWithKeys(fn (StockStatus $status) => [$status->value => $status->label()])->all();
        $usesCount = fn (array $header) => $this->typeOf($header)?->usesCount() ?? false;

        return [
            ['name' => 'material_id', 'label' => 'Bahan', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'stock_status', 'label' => 'Status stok', 'type' => 'select', 'options' => $statuses, 'rules' => ['required', 'in:good,reject']],
            ['name' => 'to_stock_status', 'label' => 'Menjadi status', 'type' => 'select', 'options' => $statuses,
                'visible' => fn (array $header) => ($header['type'] ?? '') === 'reclass', 'rules' => ['required', 'in:good,reject']],
            ['name' => 'counted_kg', 'label' => 'Hasil hitung fisik (kg)', 'type' => 'number', 'visible' => $usesCount, 'rules' => ['required', 'numeric', 'min:0', 'max:99999999']],
            ['name' => 'adjust_kg', 'label' => 'Jumlah penyesuaian (kg)', 'type' => 'number',
                'visible' => fn (array $header) => ! $usesCount($header) && $header['type'] !== '',
                'rules' => ['required', 'numeric', 'max:99999999', 'not_in:0']],
            ['name' => 'reason', 'label' => 'Alasan', 'type' => 'text',
                'rules' => fn (array $header) => $this->typeOf($header)?->needsReason() ? ['required', 'string', 'max:160'] : ['nullable', 'string', 'max:160']],
        ];
    }

    protected function hasLineInfo(): bool
    {
        return true;
    }

    protected function lineInfo(array $line, int $index): ?string
    {
        if (blank($line['material_id'] ?? null) || blank($this->header['warehouse_id'] ?? null) || blank($this->header['doc_date'] ?? null) || ! in_array($line['stock_status'] ?? '', ['good', 'reject'], true)) {
            return null;
        }

        $system = app(StockBalance::class)->balanceAt(
            (int) $this->header['warehouse_id'],
            (int) $line['material_id'],
            StockStatus::from($line['stock_status']),
            Carbon::parse($this->header['doc_date']),
        );

        $text = 'Stok sistem pada tanggal ini: '.$this->kg($system);

        if ($this->typeOf($this->header)?->usesCount() && filled($line['counted_kg'] ?? null)) {
            $text .= '. Selisih: '.$this->kg($this->weightKgOf($line, 'counted_kg', true) - $system);
        }

        return $text;
    }

    /** @param  array<string, mixed>  $header */
    private function typeOf(array $header): ?AdjustmentType
    {
        return AdjustmentType::tryFrom((string) ($header['type'] ?? ''));
    }
}
