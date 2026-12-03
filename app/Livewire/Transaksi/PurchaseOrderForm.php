<?php

namespace App\Livewire\Transaksi;

use App\Enums\WeightUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Supplier;
use App\Services\Orders\OrderDocuments;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * PO atau kontrak ke supplier (docs 04 bagian 3). Tidak mengubah stok dan tidak terikat gudang.
 * Sisa order yang pasti tidak dikirim ditutup lewat dialog "Tutup sisa" (super user).
 */
class PurchaseOrderForm extends DocumentForm
{
    public ?int $closingLineId = null;

    public string $closeKg = '';

    public string $closeReason = '';

    protected function modelClass(): string
    {
        return PurchaseOrder::class;
    }

    protected function title(): string
    {
        return 'Order (PO)';
    }

    protected function routePrefix(): string
    {
        return 'trx.orders';
    }

    /** PDF dan Excel hanya untuk order yang sudah final, supaya yang dikirim ke supplier sama dengan yang tercatat. */
    protected function exportLinks(): array
    {
        if ($this->documentId === null || $this->status !== 'posted') {
            return [];
        }

        return [
            ['label' => 'PDF', 'url' => route('trx.orders.pdf', $this->documentId), 'icon' => 'file-text'],
            ['label' => 'Excel', 'url' => route('trx.orders.excel', $this->documentId), 'icon' => 'file-spreadsheet'],
        ];
    }

    protected function defaultHeader(): array
    {
        return ['doc_date' => today()->toDateString(), 'currency' => 'USD'];
    }

    protected function defaultLine(): array
    {
        return [
            'line_no' => (string) (collect($this->lines)->max(fn (array $line) => (int) ($line['line_no'] ?? 0)) + 1),
            'received_before_golive_kg' => '0',
        ];
    }

    protected function headerFields(): array
    {
        return [
            ['name' => 'supplier_id', 'label' => 'Supplier', 'type' => 'select', 'rules' => ['required', 'exists:md_suppliers,id'], 'options' => fn (self $form) => $form->supplierOptions()],
            ['name' => 'contract_no', 'label' => 'No. kontrak', 'type' => 'text',
                'rules' => fn (array $header) => ['required', 'string', 'max:40', Rule::unique('trx_purchase_orders', 'contract_no')
                    ->where('supplier_id', (int) ($header['supplier_id'] ?: 0))->ignore($this->documentId)]],
            ['name' => 'order_seq', 'label' => 'Urutan order', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:10']],
            ['name' => 'doc_date', 'label' => 'Tanggal order', 'type' => 'date', 'rules' => ['required', 'date']],
            ['name' => 'etd_date', 'label' => 'ETD', 'type' => 'date', 'rules' => ['nullable', 'date']],
            ['name' => 'currency', 'label' => 'Mata uang', 'type' => 'select', 'options' => ['USD' => 'USD', 'CNY' => 'CNY (RMB)', 'IDR' => 'IDR'], 'rules' => ['required', 'in:USD,CNY,IDR']],
            ['name' => 'payment_terms', 'label' => 'Termin pembayaran', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:80']],
            ['name' => 'lc_no', 'label' => 'No. L/C', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
            ['name' => 'notes', 'label' => 'Catatan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
        ];
    }

    protected function lineFields(): array
    {
        return [
            ['name' => 'line_no', 'label' => 'No. baris', 'type' => 'number', 'step' => '1', 'rules' => ['required', 'integer', 'min:1', 'distinct']],
            ['name' => 'division_id', 'label' => 'Divisi', 'type' => 'select', 'rules' => ['required', 'exists:md_divisions,id'], 'options' => fn (self $form) => $form->divisionOptions()],
            ['name' => 'material_id', 'label' => 'Bahan', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'ordered_kg', 'label' => 'Dipesan (kg)', 'type' => 'number', 'rules' => ['required', 'numeric', 'gt:0', 'max:999999999']],
            ['name' => 'unit_price_per_ton', 'label' => 'Harga per ton', 'type' => 'number', 'rules' => ['nullable', 'numeric', 'min:0', 'max:999999999']],
            ['name' => 'received_before_golive_kg', 'label' => 'Sudah diterima sebelum go-live (kg)', 'type' => 'number', 'default' => '0', 'rules' => ['nullable', 'numeric', 'min:0', 'max:999999999']],
        ];
    }

    protected function headerChanged(string $field): void
    {
        if ($field !== 'supplier_id' || blank($this->header['supplier_id'])) {
            return;
        }

        $supplier = Supplier::query()->find((int) $this->header['supplier_id']);

        if ($supplier === null) {
            return;
        }

        $this->header['currency'] = $supplier->currency;

        if (blank($this->header['payment_terms'])) {
            $this->header['payment_terms'] = (string) $supplier->payment_terms;
        }
    }

    protected function extraView(): ?string
    {
        return 'livewire.transaksi.partials.po-balance';
    }

    protected function extraData(): array
    {
        if ($this->documentId === null || $this->status !== 'posted') {
            return ['balances' => collect(), 'canClose' => false];
        }

        return [
            'balances' => DB::table('vw_open_orders')->where('po_id', $this->documentId)->orderBy('line_no')->get(),
            'canClose' => auth()->user()->can('po.close'),
        ];
    }

    public function openClose(int $lineId): void
    {
        abort_unless(auth()->user()->can('po.close'), 403);

        $line = PurchaseOrderLine::query()->where('po_id', $this->documentId)->findOrFail($lineId);

        $this->closingLineId = $line->id;
        $this->closeKg = $this->unit()->inputFromKg((string) max(round($line->openKg() + (float) $line->closed_short_kg, 3), 0));
        $this->closeReason = (string) $line->closed_short_reason;
    }

    protected function convertWeightInputs(WeightUnit $from, WeightUnit $to): void
    {
        parent::convertWeightInputs($from, $to);

        $this->closeKg = $from->convertInputTo($to, $this->closeKg);
    }

    public function closeDialog(): void
    {
        $this->closingLineId = null;
        $this->closeKg = '';
        $this->closeReason = '';
        $this->resetValidation();
    }

    public function saveClose(): void
    {
        abort_unless(auth()->user()->can('po.close'), 403);

        $this->validate([
            'closeKg' => ['required', 'numeric', 'min:0'],
            'closeReason' => ['nullable', 'string', 'max:160'],
        ], [], ['closeKg' => 'jumlah yang ditutup', 'closeReason' => 'alasan']);

        $this->guard(function (): void {
            $line = PurchaseOrderLine::query()->where('po_id', $this->documentId)->findOrFail($this->closingLineId);

            app(OrderDocuments::class)->closeShort($line, $this->kgFromInput($this->closeKg), trim($this->closeReason) ?: null, auth()->user());

            $message = $this->kgFromInput($this->closeKg) > 0 ? 'Sisa order ditutup. Administrator diberi tahu.' : 'Sisa order dibuka kembali.';
            $this->closeDialog();
            $this->dispatch('toast', message: $message);
        });
    }
}
