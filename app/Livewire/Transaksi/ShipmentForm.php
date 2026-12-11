<?php

namespace App\Livewire\Transaksi;

use App\Livewire\Concerns\OffersFinalExports;
use App\Models\Receipt;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Support\StockException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kiriman atau kontainer (docs 04 bagian 4). Satu kiriman bisa berisi beberapa kontrak dan
 * beberapa gudang, jadi gudang tujuan ada di setiap baris.
 */
class ShipmentForm extends DocumentForm
{
    use OffersFinalExports;

    /** Batas pilihan baris PO yang belum dipilih, supaya daftar tetap ringan. */
    private const PO_LINE_OPTION_LIMIT = 300;

    protected function modelClass(): string
    {
        return Shipment::class;
    }

    protected function title(): string
    {
        return 'Kiriman';
    }

    protected function routePrefix(): string
    {
        return 'trx.shipments';
    }

    protected function defaultHeader(): array
    {
        return ['doc_date' => today()->toDateString()];
    }

    protected function headerFields(): array
    {
        return [
            ['name' => 'supplier_id', 'label' => 'Supplier', 'type' => 'select', 'rules' => ['required', 'exists:md_suppliers,id'], 'options' => fn (self $form) => $form->supplierOptions()],
            ['name' => 'shipment_ref', 'label' => 'Referensi kiriman', 'type' => 'text',
                'rules' => fn (array $header) => ['required', 'string', 'max:40', Rule::unique('trx_shipments', 'shipment_ref')
                    ->where('supplier_id', (int) ($header['supplier_id'] ?: 0))->ignore($this->documentId)]],
            ['name' => 'container_no', 'label' => 'No. kontainer', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:20']],
            ['name' => 'vessel_name', 'label' => 'Nama kapal', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:60']],
            ['name' => 'bl_no', 'label' => 'No. B/L', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
            ['name' => 'customs_aju_no', 'label' => 'No. aju bea cukai', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
            ['name' => 'doc_date', 'label' => 'Tanggal dokumen', 'type' => 'date', 'rules' => ['required', 'date']],
            ['name' => 'etd_date', 'label' => 'ETD', 'type' => 'date', 'rules' => ['nullable', 'date']],
            ['name' => 'eta_date', 'label' => 'ETA', 'type' => 'date', 'rules' => ['nullable', 'date']],
            ['name' => 'arrival_date', 'label' => 'Tanggal tiba', 'type' => 'date', 'rules' => ['nullable', 'date']],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function lineFields(): array
    {
        return [
            ['name' => 'po_line_id', 'label' => 'Baris PO', 'type' => 'select', 'rules' => ['required', 'exists:trx_purchase_order_lines,id'], 'options' => fn (self $form) => $form->poLineOptions()],
            ['name' => 'material_id', 'label' => 'Bahan', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'warehouse_id', 'label' => 'Gudang tujuan', 'type' => 'select', 'rules' => ['required', 'exists:md_warehouses,id'], 'options' => fn (self $form) => $form->warehouseOptions($form->lineIds('warehouse_id'), writableOnly: false)],
            ['name' => 'packing_list_kg', 'label' => 'Packing list (kg)', 'type' => 'number', 'rules' => ['required', 'numeric', 'gt:0', 'max:999999999']],
            ['name' => 'pieces', 'label' => 'Lembar', 'type' => 'number', 'step' => '1', 'rules' => ['nullable', 'integer', 'min:1']],
        ];
    }

    protected function headerChanged(string $field): void
    {
        if ($field === 'supplier_id') {
            foreach ($this->lines as $index => $line) {
                $this->lines[$index]['po_line_id'] = '';
            }
        }
    }

    protected function lineChanged(int $index, string $field): void
    {
        if ($field !== 'po_line_id' || blank($this->lines[$index]['po_line_id'])) {
            return;
        }

        $row = DB::table('vw_open_orders')->where('po_line_id', (int) $this->lines[$index]['po_line_id'])->first();

        if ($row !== null) {
            $this->lines[$index]['material_id'] = (string) $row->material_id;
            $this->lines[$index]['warehouse_id'] = (string) $row->warehouse_id;
        }
    }

    protected function assertSavable(): void
    {
        foreach ($this->lines as $line) {
            $poLine = DB::table('trx_purchase_order_lines as pol')
                ->join('trx_purchase_orders as po', 'po.id', '=', 'pol.po_id')
                ->where('pol.id', (int) $line['po_line_id'])
                ->first(['pol.material_id', 'po.supplier_id']);

            if ($poLine === null || (int) $poLine->supplier_id !== (int) $this->header['supplier_id']) {
                throw new StockException('Baris PO harus milik supplier yang dipilih.');
            }

            if ((int) $poLine->material_id !== (int) $line['material_id']) {
                throw new StockException('Bahan pada baris kiriman harus sama dengan bahan di baris PO.');
            }
        }
    }

    /**
     * Baris PO final milik supplier yang masih punya sisa, ditambah yang sudah dipilih. Baris yang sudah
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
            ->mapWithKeys(fn (object $row) => [$row->po_line_id => $row->contract_no.' #'.$row->line_no.' · '.$row->division_code.' · '.$row->material_name.' · sisa '.$this->unit()->formatWithSymbol((float) $row->open_kg)])
            ->all();
    }

    protected function extraView(): ?string
    {
        return 'livewire.transaksi.partials.shipment-receipts';
    }

    protected function extraData(): array
    {
        if ($this->documentId === null || $this->status === 'draft') {
            return ['lines' => collect(), 'receipts' => collect(), 'transit' => null];
        }

        $shipment = Shipment::query()->findOrFail($this->documentId);

        return [
            'lines' => ShipmentLine::query()->with(['material', 'warehouse'])->where('shipment_id', $shipment->id)->orderBy('id')->get(),
            'receipts' => Receipt::query()->with('warehouse')->where('shipment_id', $shipment->id)->orderBy('id')->get(),
            'transit' => Shipment::transitLabel($shipment->transitStatus()),
        ];
    }
}
