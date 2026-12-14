<?php

namespace App\Livewire\Transaksi;

use App\Enums\WeightUnit;
use App\Livewire\Concerns\OffersFinalExports;
use App\Models\Division;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Setting;
use App\Models\Supplier;
use App\Services\Orders\OrderDocuments;
use App\Support\StockException;
use App\Support\WarehouseAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * PO atau kontrak ke supplier (docs 04 bagian 3). Tidak mengubah stok dan tidak terikat gudang.
 * Sisa order yang pasti tidak dikirim ditutup lewat dialog "Tutup sisa" (super user).
 */
class PurchaseOrderForm extends DocumentForm
{
    use OffersFinalExports;

    public ?int $closingLineId = null;

    public string $closeKg = '';

    public string $closeReason = '';

    /** @var list<int>|null Baris milik gudang lain, dihitung sekali per permintaan. */
    private ?array $warehouseLockedIdsCache = null;

    /** @var array<int, string>|null Baris yang dikunci super user atau administrator (id => keterangan), dihitung sekali per permintaan. */
    private ?array $adminLockedNotesCache = null;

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
            ['name' => 'division_id', 'label' => 'Divisi', 'type' => 'select', 'rules' => ['required', 'exists:md_divisions,id'], 'options' => fn (self $form) => $form->divisionOptions(null, $form->lineIds('division_id')),
                'rowField' => fn (array $line): array => $this->isWarehouseUser() && ! $this->isLineLocked($line)
                    ? ['options' => $this->divisionOptions((int) auth()->user()->warehouse_id, $this->selectedIds($line['division_id'] ?? null)), 'emptyText' => 'Gudang Anda belum punya divisi']
                    : []],
            ['name' => 'material_id', 'label' => 'Bahan', 'type' => 'material', 'rules' => ['required', 'exists:md_materials,id']],
            ['name' => 'ordered_kg', 'label' => 'Dipesan (kg)', 'type' => 'number', 'rules' => ['required', 'numeric', 'gt:0', 'max:999999999']],
            ['name' => 'unit_price_per_ton', 'label' => 'Harga per ton', 'type' => 'number', 'rules' => ['nullable', 'numeric', 'min:0', 'max:999999999']],
            ['name' => 'received_before_golive_kg', 'label' => 'Sudah diterima sebelum go-live (kg)', 'type' => 'number', 'default' => '0', 'rules' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
                // Disembunyikan lewat Pengaturan setelah go-live. Nilai yang sudah tersimpan tetap ikut tersimpan dan tetap dihitung.
                'hideInForm' => ! Setting::bool('show_pre_golive_received')],
        ];
    }

    /**
     * User yang terikat gudang boleh membuat PO baru (hanya draft, hanya baris divisi gudangnya).
     * Setelah PO dibuat, ia hanya mengubah baris gudangnya. Header dan finalisasi bukan haknya.
     */
    private function isWarehouseUser(): bool
    {
        return WarehouseAccess::isRestricted(auth()->user());
    }

    protected function canEditHeader(): bool
    {
        return $this->documentId === null || ! $this->isWarehouseUser();
    }

    protected function canPost(): bool
    {
        return parent::canPost() && ! $this->isWarehouseUser();
    }

    /**
     * Baris terkunci: milik gudang lain (untuk user gudang) dan baris yang dikunci super user atau administrator.
     * Kunci hanya berlaku selama PO masih draft, dan berlaku untuk semua user sampai kuncinya dibuka.
     *
     * @return list<int>
     */
    protected function lockedLineIds(): array
    {
        return array_values(array_unique([...$this->warehouseLockedIds(), ...array_keys($this->adminLockedNotes())]));
    }

    /** @return list<int> */
    private function warehouseLockedIds(): array
    {
        if (! $this->isWarehouseUser() || $this->documentId === null) {
            return [];
        }

        return $this->warehouseLockedIdsCache ??= PurchaseOrderLine::query()
            ->where('po_id', $this->documentId)
            ->whereIn('division_id', Division::query()->whereDoesntHave('warehouses', fn ($warehouses) => $warehouses->whereKey(auth()->user()->warehouse_id))->select('id'))
            ->pluck('id')->map(fn (mixed $id) => (int) $id)->all();
    }

    /** @return array<int, string> */
    private function adminLockedNotes(): array
    {
        if ($this->documentId === null || $this->status !== 'draft') {
            return [];
        }

        return $this->adminLockedNotesCache ??= PurchaseOrderLine::query()
            ->with('locker:id,name')
            ->where('po_id', $this->documentId)
            ->whereNotNull('locked_at')
            ->get()
            ->mapWithKeys(fn (PurchaseOrderLine $line) => [
                (int) $line->id => 'Dikunci'.($line->locker ? ' oleh '.$line->locker->name : '').' pada '.$line->locked_at->timezone(config('app.timezone'))->format('d/m/Y H:i').'. Buka kunci dulu untuk mengubahnya.',
            ])
            ->all();
    }

    protected function lockedLineNotes(): array
    {
        $notes = array_fill_keys($this->warehouseLockedIds(), 'Baris gudang lain, terkunci. Hanya bisa diubah user gudangnya');

        return $this->adminLockedNotes() + $notes;
    }

    protected function lockedLinesFootnote(): ?string
    {
        $parts = [];

        if ($this->adminLockedNotes() !== []) {
            $parts[] = 'Baris bergembok dikunci oleh Super User atau Administrator. Baris itu tidak bisa diubah atau dihapus sampai kuncinya dibuka.';
        }

        if ($this->warehouseLockedIds() !== []) {
            $parts[] = 'Baris milik gudang lain hanya bisa diubah user gudang itu, user tanpa gudang, atau Super User.';
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    protected function canToggleLineLock(): bool
    {
        return $this->documentId !== null && $this->status === 'draft' && auth()->user()->can('po.lock');
    }

    /** Kunci atau buka kunci satu baris. Hanya Super User dan Administrator, hanya untuk PO draft. */
    public function toggleLineLock(int $lineId): void
    {
        abort_unless(auth()->user()->can('po.lock'), 403);

        $this->guard(function () use ($lineId): void {
            $order = PurchaseOrder::query()->findOrFail($this->documentId);

            if (! $order->isDraft()) {
                throw new StockException('Kunci baris hanya untuk PO yang masih draft.');
            }

            $line = PurchaseOrderLine::query()->where('po_id', $order->id)->findOrFail($lineId);
            $locking = ! $line->isLocked();

            $line->forceFill($locking
                ? ['locked_at' => now(), 'locked_by' => auth()->id()]
                : ['locked_at' => null, 'locked_by' => null])->save();

            $this->adminLockedNotesCache = null;

            // Baris dimuat ulang dari data tersimpan, supaya yang terkunci sama dengan yang ada di database.
            foreach ($this->lines as $index => $row) {
                if ((int) ($row['id'] ?? 0) === $line->id) {
                    $this->lines[$index] = $this->lineRow($line->fresh());
                }
            }

            $this->dispatch('toast', message: $locking
                ? 'Baris '.$line->line_no.' dikunci.'
                : 'Kunci baris '.$line->line_no.' dibuka.');
        });
    }

    protected function assertDiscardable(Model $document): void
    {
        if ($document->lines()->whereNotNull('locked_at')->exists()) {
            throw new StockException('Draft ini punya baris yang dikunci. Buka kunci barisnya dulu sebelum menghapus draft.');
        }
    }

    /**
     * PO yang sudah memakai nomor kontrak ini untuk supplier yang sama. Dipakai untuk mengarahkan user
     * ke PO yang ada (tambah baris di sana), bukan membuat PO kembar.
     */
    private function existingOrderForContract(): ?PurchaseOrder
    {
        $contract = trim((string) ($this->header['contract_no'] ?? ''));
        $supplierId = (int) ($this->header['supplier_id'] ?? 0);

        if ($contract === '' || $supplierId === 0) {
            return null;
        }

        return PurchaseOrder::query()
            ->where('supplier_id', $supplierId)
            ->where('contract_no', $contract)
            ->when($this->documentId, fn ($query) => $query->whereKeyNot($this->documentId))
            ->first();
    }

    /**
     * Tautan ke PO yang ada, hanya setelah penyimpanan ditolak karena nomor kontrak kembar.
     *
     * @return array{label: string, url: string}|null
     */
    private function duplicateContractOrder(): ?array
    {
        if (! $this->getErrorBag()->has('header.contract_no')) {
            return null;
        }

        $order = $this->existingOrderForContract();

        return $order === null ? null : [
            'label' => $order->doc_no ?: 'Draft #'.$order->id,
            'url' => route($this->routePrefix().'.edit', ['document' => $order->id]),
        ];
    }

    protected function validationMessages(): array
    {
        $order = $this->existingOrderForContract();

        return [
            ...parent::validationMessages(),
            'header.contract_no.unique' => 'Nomor kontrak ini sudah ada'.($order ? ' ('.($order->doc_no ?: 'draft #'.$order->id).')' : '').'. Buka PO yang ada dan tambahkan baris di sana.',
        ];
    }

    protected function assertSavable(): void
    {
        if (! $this->isWarehouseUser()) {
            return;
        }

        $ownDivisions = Division::query()->whereHas('warehouses', fn ($warehouses) => $warehouses->whereKey(auth()->user()->warehouse_id))->pluck('id')->all();

        foreach ($this->lines as $line) {
            if ($this->isLineLocked($line)) {
                continue;
            }

            if (! in_array((int) $line['division_id'], $ownDivisions, true)) {
                throw new StockException('Anda hanya bisa mengisi baris untuk divisi di gudang Anda sendiri.');
            }
        }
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
        $duplicate = $this->duplicateContractOrder();

        if ($this->documentId === null || $this->status !== 'posted') {
            return ['balances' => collect(), 'perPiece' => [], 'canClose' => false, 'showPreGoLive' => false, 'duplicateOrder' => $duplicate];
        }

        $balances = DB::table('vw_open_orders')->where('po_id', $this->documentId)->orderBy('line_no')->get();

        return [
            'duplicateOrder' => $duplicate,
            'balances' => $balances,
            'perPiece' => Material::query()->whereIn('id', $balances->pluck('material_id'))->whereNotNull('weight_per_piece_kg')
                ->pluck('weight_per_piece_kg', 'id')->map(fn (mixed $weight) => (float) $weight)->all(),
            'canClose' => auth()->user()->can('po.close'),
            // Kolom ini tetap tampil bila ada baris yang memakainya, supaya hitungan sisa order bisa diperiksa.
            'showPreGoLive' => Setting::bool('show_pre_golive_received') || $balances->contains(fn (object $row): bool => (float) $row->received_before_golive_kg > 0),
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
