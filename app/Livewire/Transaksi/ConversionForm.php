<?php

namespace App\Livewire\Transaksi;

use App\Enums\StockStatus;
use App\Livewire\Concerns\OffersFinalExports;
use App\Models\Conversion;
use App\Services\Stock\StockBalance;
use App\Support\StockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Konversi bahan, misalnya plong circle 0,4 × 295 menjadi 0,4 × 285 (potong pinggir).
 * Satu bahan asal menjadi satu atau beberapa bahan hasil; selisih beratnya otomatis menjadi afalan.
 * Bukan pemakaian, jadi tidak memengaruhi pemakaian bulanan dan daya tahan stok.
 */
class ConversionForm extends DocumentForm
{
    use OffersFinalExports;

    protected function modelClass(): string
    {
        return Conversion::class;
    }

    protected function title(): string
    {
        return 'Konversi bahan';
    }

    protected function routePrefix(): string
    {
        return 'trx.conversions';
    }

    protected function defaultHeader(): array
    {
        return ['doc_date' => today()->toDateString(), 'warehouse_id' => $this->defaultWarehouseId(), 'stock_status' => 'good'];
    }

    protected function headerFields(): array
    {
        return [
            ['name' => 'doc_date', 'label' => 'Tanggal', 'type' => 'date', 'rules' => ['required', 'date']],
            ['name' => 'warehouse_id', 'label' => 'Gudang', 'type' => 'select', 'rules' => ['required', 'exists:md_warehouses,id'],
                'options' => fn (self $form) => $form->warehouseOptions((int) ($form->header['warehouse_id'] ?? 0))],
            ['name' => 'source_material_id', 'label' => 'Bahan asal', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'stock_status', 'label' => 'Status stok', 'type' => 'select', 'rules' => ['required', 'in:good,reject'],
                'options' => collect(StockStatus::cases())->mapWithKeys(fn (StockStatus $status) => [$status->value => $status->label()])->all()],
            ['name' => 'source_kg', 'label' => 'Berat bahan asal (kg)', 'type' => 'number', 'live' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:99999999']],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function lineFields(): array
    {
        return [
            ['name' => 'material_id', 'label' => 'Bahan hasil', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'result_kg', 'label' => 'Berat hasil (kg)', 'type' => 'number', 'live' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:99999999']],
        ];
    }

    protected function extraView(): ?string
    {
        return 'livewire.transaksi.partials.conversion-summary';
    }

    /**
     * Ringkasan berat dari isian yang sedang tampil: asal, hasil, afalan, dan stok bahan asal.
     *
     * @return array<string, mixed>
     */
    protected function extraData(): array
    {
        $source = $this->sourceKg();
        $results = $this->resultKg();

        return [
            'source' => $source,
            'results' => $results,
            'scrap' => $source - $results,
            'scrapPercent' => $source > 0 ? max($source - $results, 0) / $source * 100 : 0,
            'available' => $this->availableSourceStock(),
        ];
    }

    protected function assertSavable(): void
    {
        $sourceMaterialId = (int) $this->header['source_material_id'];

        foreach ($this->lines as $line) {
            if ((int) $line['material_id'] === $sourceMaterialId) {
                throw new StockException('Bahan hasil tidak boleh sama dengan bahan asal.');
            }
        }

        if (collect($this->lines)->pluck('material_id')->duplicates()->isNotEmpty()) {
            throw new StockException('Satu bahan hasil hanya boleh muncul satu kali. Gabungkan beratnya dalam satu baris.');
        }

        if ($this->resultKg() - $this->sourceKg() > 0.0005) {
            throw new StockException('Jumlah berat hasil tidak boleh melebihi berat bahan asal.');
        }
    }

    protected function write(Model $document): Model
    {
        $document = parent::write($document);
        $document->recalculateScrap();

        return $document;
    }

    protected function pieceMaterialKey(array $field, bool $inLine): ?string
    {
        return $inLine ? 'material_id' : ($field['name'] === 'source_kg' ? 'source_material_id' : null);
    }

    private function sourceKg(): float
    {
        return $this->weightKgOf($this->header, 'source_kg', false);
    }

    private function resultKg(): float
    {
        return (float) collect($this->lines)->sum(fn (array $line) => $this->weightKgOf($line, 'result_kg', true));
    }

    private function availableSourceStock(): ?float
    {
        $status = StockStatus::tryFrom((string) ($this->header['stock_status'] ?? ''));

        if ($status === null || blank($this->header['warehouse_id'] ?? null) || blank($this->header['source_material_id'] ?? null) || blank($this->header['doc_date'] ?? null)) {
            return null;
        }

        return app(StockBalance::class)->balanceAt(
            (int) $this->header['warehouse_id'],
            (int) $this->header['source_material_id'],
            $status,
            Carbon::parse($this->header['doc_date']),
        );
    }
}
