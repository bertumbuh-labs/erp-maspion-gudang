<?php

namespace App\Livewire\Transaksi;

use App\Enums\ReceiptSource;
use App\Enums\StockStatus;
use App\Livewire\Concerns\OffersFinalExports;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use Illuminate\Support\Facades\DB;

/**
 * Penerimaan barang per gudang (docs 04 bagian 5). Untuk kiriman impor, baris diisi dari
 * packing list dan petugas tinggal memasukkan berat timbang.
 */
class ReceiptForm extends DocumentForm
{
    use OffersFinalExports;

    /** Batas pilihan baris PO yang belum dipilih, supaya daftar tetap ringan. */
    private const PO_LINE_OPTION_LIMIT = 300;

    protected function modelClass(): string
    {
        return Receipt::class;
    }

    protected function title(): string
    {
        return 'Penerimaan';
    }

    protected function routePrefix(): string
    {
        return 'trx.receipts';
    }

    protected function defaultHeader(): array
    {
        return [
            'doc_date' => today()->toDateString(),
            'warehouse_id' => $this->defaultWarehouseId(),
            'source' => ReceiptSource::ImportShipment->value,
        ];
    }

    protected function defaultLine(): array
    {
        return ['quality' => 'good'];
    }

    protected function weightField(): ?string
    {
        return 'received_kg';
    }

    protected function headerFields(): array
    {
        $sources = collect(ReceiptSource::cases())->mapWithKeys(fn (ReceiptSource $source) => [$source->value => $source->label()])->all();

        return [
            ['name' => 'doc_date', 'label' => 'Tanggal terima', 'type' => 'date', 'rules' => ['required', 'date']],
            ['name' => 'warehouse_id', 'label' => 'Gudang', 'type' => 'select', 'rules' => ['required', 'exists:md_warehouses,id'],
                'options' => fn (self $form) => $form->warehouseOptions((int) ($form->header['warehouse_id'] ?? 0))],
            ['name' => 'source', 'label' => 'Sumber', 'type' => 'select', 'options' => $sources, 'rules' => ['required', 'in:'.implode(',', array_keys($sources))]],
            ['name' => 'supplier_id', 'label' => 'Supplier', 'type' => 'select', 'rules' => ['required', 'exists:md_suppliers,id'],
                'visible' => fn (array $header) => $this->sourceOf($header)?->needsSupplier() ?? false,
                'options' => fn (self $form) => $form->supplierOptions()],
            ['name' => 'shipment_id', 'label' => 'Kiriman', 'type' => 'select', 'rules' => ['required', 'exists:trx_shipments,id'],
                'visible' => fn (array $header) => ($header['source'] ?? '') === ReceiptSource::ImportShipment->value,
                'options' => fn (self $form) => $form->shipmentOptions(),
                'hint' => 'Kiriman final yang punya isi untuk gudang ini.'],
            ['name' => 'delivery_note_no', 'label' => 'No. surat jalan', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function lineFields(): array
    {
        return [
            ['name' => 'material_id', 'label' => 'Bahan', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'shipment_line_id', 'label' => 'Baris kiriman', 'type' => 'select', 'rules' => ['nullable', 'exists:trx_shipment_lines,id'],
                'visible' => fn (array $header) => ($header['source'] ?? '') === ReceiptSource::ImportShipment->value,
                'options' => fn (self $form) => $form->shipmentLineOptions()],
            ['name' => 'po_line_id', 'label' => 'Baris PO', 'type' => 'select', 'rules' => ['nullable', 'exists:trx_purchase_order_lines,id'],
                'options' => fn (self $form) => $form->poLineOptions()],
            ['name' => 'received_kg', 'label' => 'Berat timbang (kg)', 'type' => 'number', 'live' => true, 'rules' => ['required', 'numeric', 'gt:0', 'max:99999999']],
            ['name' => 'pieces', 'label' => 'Lembar', 'type' => 'number', 'live' => true, 'step' => '1', 'rules' => ['nullable', 'integer', 'min:1']],
            ['name' => 'quality', 'label' => 'Kualitas', 'type' => 'select', 'rules' => ['required', 'in:good,reject'],
                'options' => collect(StockStatus::cases())->mapWithKeys(fn (StockStatus $status) => [$status->value => $status->label()])->all()],
            ['name' => 'quality_note', 'label' => 'Catatan kualitas', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:160']],
        ];
    }

    protected function hasLineInfo(): bool
    {
        return true;
    }

    /**
     * Selisih berat timbang terhadap packing list, dibandingkan dengan toleransi di pengaturan.
     */
    protected function lineInfo(array $line, int $index): ?string
    {
        $notes = [];

        if (filled($line['shipment_line_id'] ?? null)) {
            $shipmentLine = ShipmentLine::query()->find((int) $line['shipment_line_id']);

            if ($shipmentLine) {
                $packing = (float) $shipmentLine->packing_list_kg;
                $notes[] = 'Packing list: '.$this->kg($packing);

                if (filled($line['received_kg'] ?? null) && $packing > 0) {
                    $variance = ($this->weightKgOf($line, 'received_kg', true) - $packing) / $packing * 100;
                    $tolerance = Setting::number('receipt_variance_pct', 1);
                    $notes[] = sprintf('Selisih %s%%%s', number_format($variance, 2, ',', '.'), abs($variance) > $tolerance ? ', melebihi toleransi '.number_format($tolerance, 2, ',', '.').'%' : '');
                }
            }
        }

        return $notes === [] ? null : implode('. ', $notes);
    }

    protected function headerChanged(string $field): void
    {
        if ($field === 'source') {
            $this->header['supplier_id'] = $this->sourceOf($this->header)?->needsSupplier() ? ($this->header['supplier_id'] ?? '') : '';
            $this->header['shipment_id'] = ($this->header['source'] ?? '') === ReceiptSource::ImportShipment->value ? ($this->header['shipment_id'] ?? '') : '';
        }

        if ($field === 'supplier_id') {
            $this->header['shipment_id'] = '';
        }

        if (in_array($field, ['shipment_id', 'warehouse_id'], true)) {
            $this->fillFromShipment();
        }
    }

    protected function lineChanged(int $index, string $field): void
    {
        if ($field === 'shipment_line_id' && filled($this->lines[$index]['shipment_line_id'])) {
            $shipmentLine = ShipmentLine::query()->find((int) $this->lines[$index]['shipment_line_id']);

            if ($shipmentLine) {
                $this->lines[$index]['material_id'] = (string) $shipmentLine->material_id;
                $this->lines[$index]['po_line_id'] = (string) $shipmentLine->po_line_id;
                $this->lines[$index]['pieces'] = $shipmentLine->pieces === null ? '' : (string) $shipmentLine->pieces;
            }
        }
    }

    /**
     * Isi baris dari packing list bila baris masih kosong. Berat timbang dibiarkan kosong.
     */
    private function fillFromShipment(): void
    {
        $untouched = collect($this->lines)->every(fn (array $line) => blank($line['material_id'] ?? null) && blank($line['received_kg'] ?? null));

        if (! $untouched || blank($this->header['shipment_id'] ?? null) || blank($this->header['warehouse_id'] ?? null)) {
            return;
        }

        $shipment = Shipment::query()->find((int) $this->header['shipment_id']);

        if ($shipment === null) {
            return;
        }

        $this->header['supplier_id'] = (string) $shipment->supplier_id;

        $lines = $shipment->lines()->where('warehouse_id', (int) $this->header['warehouse_id'])->orderBy('id')->get();

        if ($lines->isNotEmpty()) {
            $this->lines = $lines->map(fn (ShipmentLine $shipmentLine) => [
                ...$this->blankLine(),
                'material_id' => (string) $shipmentLine->material_id,
                'shipment_line_id' => (string) $shipmentLine->id,
                'po_line_id' => (string) $shipmentLine->po_line_id,
                'pieces' => $shipmentLine->pieces === null ? '' : (string) $shipmentLine->pieces,
            ])->all();
        }
    }

    /** @return array<int, string> */
    public function shipmentOptions(): array
    {
        if (blank($this->header['warehouse_id'] ?? null)) {
            return [];
        }

        $warehouseId = (int) $this->header['warehouse_id'];
        $selected = (int) ($this->header['shipment_id'] ?? 0);

        $supplierId = filled($this->header['supplier_id'] ?? null) ? (int) $this->header['supplier_id'] : null;

        $chosen = Shipment::query()->with('supplier')->whereKey($selected)
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->get();

        $open = Shipment::query()->with('supplier')
            ->posted()->whereHas('lines', fn ($lines) => $lines->where('warehouse_id', $warehouseId))
            ->whereKeyNot($selected)
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->orderByDesc('doc_date')->limit(100)->get();

        return $chosen->concat($open)->sortByDesc('doc_date')
            ->mapWithKeys(fn (Shipment $shipment) => [$shipment->id => $shipment->shipment_ref.' · '.$shipment->supplier->code.' · '.$shipment->doc_no])
            ->all();
    }

    /** @return array<int, string> */
    public function shipmentLineOptions(): array
    {
        if (blank($this->header['shipment_id'] ?? null)) {
            return [];
        }

        return ShipmentLine::query()->with('material')
            ->where('shipment_id', (int) $this->header['shipment_id'])
            ->when(filled($this->header['warehouse_id'] ?? null), fn ($query) => $query->where('warehouse_id', (int) $this->header['warehouse_id']))
            ->orderBy('id')->get()
            ->mapWithKeys(fn (ShipmentLine $line) => [$line->id => $line->material->display_name.' · '.$this->unit()->formatWithSymbol((float) $line->packing_list_kg)])
            ->all();
    }

    /**
     * Baris PO milik supplier yang masih punya sisa, ditambah yang sedang terpilih. Baris yang sudah
     * dipilih selalu ikut walau di luar batas jumlah pilihan, supaya kolom tidak tampil kosong.
     *
     * @return array<int, string>
     */
    public function poLineOptions(): array
    {
        if (blank($this->header['supplier_id'] ?? null)) {
            return [];
        }

        $selected = collect($this->lines)->pluck('po_line_id')->filter()->map(fn ($id) => (int) $id)->all();
        $supplierId = (int) $this->header['supplier_id'];

        $chosen = DB::table('vw_open_orders')
            ->where('supplier_id', $supplierId)
            ->whereIn('po_line_id', $selected)
            ->get();

        $open = DB::table('vw_open_orders')
            ->where('supplier_id', $supplierId)
            ->where('open_kg', '>', 0)
            ->whereNotIn('po_line_id', $selected)
            ->orderBy('contract_no')->orderBy('line_no')->limit(self::PO_LINE_OPTION_LIMIT)->get();

        return $chosen->concat($open)
            ->sortBy([['contract_no', 'asc'], ['line_no', 'asc']])
            ->mapWithKeys(fn (object $row) => [$row->po_line_id => $row->contract_no.' #'.$row->line_no.' · '.$row->material_name.' · sisa '.$this->unit()->formatWithSymbol((float) $row->open_kg)])
            ->all();
    }

    /** @param  array<string, mixed>  $header */
    private function sourceOf(array $header): ?ReceiptSource
    {
        return ReceiptSource::tryFrom((string) ($header['source'] ?? ''));
    }
}
