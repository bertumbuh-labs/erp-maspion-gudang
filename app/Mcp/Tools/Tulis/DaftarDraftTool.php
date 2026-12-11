<?php

namespace App\Mcp\Tools\Tulis;

use App\Mcp\Tools\GudangTool;
use App\Models\Adjustment;
use App\Models\Issue;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\Shipment;
use App\Models\Transfer;
use App\Services\Orders\PurchaseOrderDrafts;
use App\Services\Orders\ShipmentDrafts;
use BackedEnum;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_my_drafts')]
#[IsReadOnly]
#[IsIdempotent]
#[Description('Daftar dokumen di ERP lengkap dengan nomor dan tautannya: order (purchase_order), kiriman (shipment), penerimaan (receipt), pengeluaran (issue), transfer, dan penyesuaian (adjustment). Bawaannya hanya draft order dan kiriman buatan Claude yang belum disentuh manusia; pakai ini bila lupa nomor draft sebelum update_*_draft atau delete_draft. Isi scope "all" untuk semua dokumen apa pun pembuatnya (hanya baca; yang bukan buatan Claude tidak bisa diubah atau dihapus Claude), dan status untuk draft, final, atau batal. Isi doc_no untuk satu dokumen lengkap (header dan semua baris, termasuk apakah Claude boleh mengubahnya), misalnya untuk mencocokkannya dengan PDF sumber dan melaporkan selisihnya. Hanya super user dan administrator.')]
class DaftarDraftTool extends GudangTool
{
    public const PERMISSION = 'mcp.write';

    /** Jenis dokumen yang bisa dibuat dan diubah Claude (punya penanda mcp_draft). */
    private const CLAUDE_TYPES = ['purchase_order', 'shipment'];

    private const TYPES = ['purchase_order', 'shipment', 'receipt', 'issue', 'transfer', 'adjustment'];

    private const SCOPES = ['claude', 'all'];

    private const STATUSES = ['draft', 'posted', 'void', 'all'];

    private const MAX_PER_TYPE = 30;

    public function shouldRegister(): bool
    {
        return auth()->user()?->can(self::PERMISSION) === true;
    }

    public function handle(Request $request, PurchaseOrderDrafts $orderDrafts, ShipmentDrafts $shipmentDrafts): Response|ResponseFactory
    {
        if ($request->user()?->can(self::PERMISSION) !== true) {
            return Response::error('list_my_drafts hanya untuk super user dan administrator.');
        }

        $data = $request->validate([
            'type' => ['nullable', 'string', 'in:'.implode(',', self::TYPES)],
            'scope' => ['nullable', 'string', 'in:'.implode(',', self::SCOPES)],
            'status' => ['nullable', 'string', 'in:'.implode(',', self::STATUSES)],
            'doc_no' => ['nullable', 'string', 'max:30'],
        ], [
            'type.in' => "Jenis ':input' tidak dikenal. Pilihan: ".implode(', ', self::TYPES).'.',
            'scope.in' => "Cakupan ':input' tidak dikenal. Pilihan: ".implode(', ', self::SCOPES).'.',
            'status.in' => "Status ':input' tidak dikenal. Pilihan: ".implode(', ', self::STATUSES).'.',
        ]);

        if (filled($data['doc_no'] ?? null)) {
            return $this->detail(trim($data['doc_no']), $orderDrafts, $shipmentDrafts);
        }

        $type = filled($data['type'] ?? null) ? $data['type'] : null;
        $claudeOnly = ($data['scope'] ?? 'claude') !== 'all';
        $status = $claudeOnly ? 'draft' : ($data['status'] ?? 'draft');

        $types = collect($type === null ? self::TYPES : [$type])
            ->when($claudeOnly, fn ($collection) => $collection->intersect(self::CLAUDE_TYPES));

        $documents = collect();
        $total = 0;

        foreach ($types as $kind) {
            $query = $this->query($kind)
                ->when($status !== 'all', fn (Builder $builder) => $builder->where('status', $status))
                ->when($claudeOnly, fn (Builder $builder) => $builder->where('mcp_draft', true));

            $total += (clone $query)->count();

            $documents = $documents->concat($query->latest('id')->limit(self::MAX_PER_TYPE)->get()
                ->map(fn (Model $document): array => $this->summary($kind, $document)));
        }

        $documents = $documents->sortByDesc('created_at')->values();

        return Response::structured([
            'summary' => $this->listSummary($documents->count(), $total, $claudeOnly, $type, $status, $documents->where('editable_by_claude', true)->count()),
            'scope' => $claudeOnly ? 'claude' : 'all',
            'status_filter' => $status,
            'total_documents' => $total,
            'truncated' => $total > $documents->count(),
            'documents' => $documents->all(),
        ]);
    }

    private function listSummary(int $shown, int $total, bool $claudeOnly, ?string $type, string $status, int $editable): string
    {
        if ($claudeOnly && $type !== null && ! in_array($type, self::CLAUDE_TYPES, true)) {
            return 'Claude hanya membuat draft order dan kiriman. Isi scope "all" untuk membaca dokumen jenis ini.';
        }

        if ($shown === 0) {
            return $claudeOnly
                ? 'Tidak ada draft buatan Claude yang masih menunggu. Dokumen buatan manusia atau yang sudah disimpan manusia di ERP tidak ikut terdaftar; isi scope "all" untuk melihatnya.'
                : 'Tidak ada dokumen yang cocok di ERP.';
        }

        if ($claudeOnly) {
            return "{$shown} draft buatan Claude menunggu pemeriksaan manusia di ERP.";
        }

        $more = $total > $shown ? " (ditampilkan {$shown} terbaru per jenis, persempit dengan type atau status)" : '';
        $label = $status === 'all' ? 'dokumen' : "dokumen berstatus {$status}";

        return "{$total} {$label} di ERP{$more}, {$editable} di antaranya masih bisa diubah Claude.";
    }

    /**
     * @return Builder<Model>
     */
    private function query(string $kind): Builder
    {
        return match ($kind) {
            'purchase_order' => PurchaseOrder::query()->with(['supplier:id,code', 'creator:id,name'])->withCount('lines')->withSum('lines', 'ordered_kg'),
            'shipment' => Shipment::query()->with(['supplier:id,code', 'creator:id,name'])->withCount('lines')->withSum('lines', 'packing_list_kg'),
            'receipt' => Receipt::query()->with(['warehouse:id,code', 'supplier:id,code', 'creator:id,name'])->withCount('lines')->withSum('lines', 'received_kg'),
            'issue' => Issue::query()->with(['warehouse:id,code', 'division:id,code', 'creator:id,name'])->withCount('lines')->withSum('lines', 'issued_kg'),
            'transfer' => Transfer::query()->with(['fromWarehouse:id,code', 'toWarehouse:id,code', 'creator:id,name'])->withCount('lines')->withSum('lines', 'qty_kg'),
            'adjustment' => Adjustment::query()->with(['warehouse:id,code', 'creator:id,name'])->withCount('lines'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(string $kind, Model $document): array
    {
        [$reference, $supplier, $warehouse, $totalKg, $route] = match ($kind) {
            'purchase_order' => [$document->contract_no, $document->supplier->code, null, $document->lines_sum_ordered_kg, 'trx.orders.edit'],
            'shipment' => [$document->shipment_ref, $document->supplier->code, null, $document->lines_sum_packing_list_kg, 'trx.shipments.edit'],
            'receipt' => [$document->delivery_note_no, $document->supplier?->code, $document->warehouse->code, $document->lines_sum_received_kg, 'trx.receipts.edit'],
            'issue' => [$document->division?->code, null, $document->warehouse->code, $document->lines_sum_issued_kg, 'trx.issues.edit'],
            'transfer' => [null, null, $document->fromWarehouse->code.' → '.$document->toWarehouse->code, $document->lines_sum_qty_kg, 'trx.transfers.edit'],
            'adjustment' => [$this->value($document->type), null, $document->warehouse->code, null, 'trx.adjustments.edit'],
        };

        $claude = in_array($kind, self::CLAUDE_TYPES, true) && $document->mcp_draft === true && $document->isDraft();

        return [
            'type' => $kind,
            'doc_no' => $document->doc_no,
            'status' => $this->value($document->status),
            'reference' => $reference,
            'supplier' => $supplier,
            'warehouse' => $warehouse,
            'doc_date' => $document->doc_date->toDateString(),
            'lines' => (int) $document->lines_count,
            'total_kg' => $totalKg === null ? null : round((float) $totalKg, 3),
            'origin' => in_array($kind, self::CLAUDE_TYPES, true) && $document->mcp_draft === true ? 'claude' : 'manual',
            'editable_by_claude' => $claude,
            'created_at' => $document->created_at->toDateTimeString(),
            'created_by' => $document->creator?->name,
            'url' => route($route, ['document' => $document->id]),
        ];
    }

    private function value(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }

    private function detail(string $docNo, PurchaseOrderDrafts $orderDrafts, ShipmentDrafts $shipmentDrafts): Response|ResponseFactory
    {
        $order = PurchaseOrder::where('doc_no', $docNo)->with(['supplier', 'lines.division', 'lines.material'])->first();

        if ($order !== null) {
            return Response::structured($this->orderDetail($order, $orderDrafts->editabilityProblem($order)));
        }

        $shipment = Shipment::where('doc_no', $docNo)->with(['supplier', 'lines.poLine.purchaseOrder', 'lines.poLine.division', 'lines.material', 'lines.warehouse'])->first();

        if ($shipment !== null) {
            return Response::structured($this->shipmentDetail($shipment, $shipmentDrafts->editabilityProblem($shipment)));
        }

        $receipt = Receipt::where('doc_no', $docNo)->with(['warehouse', 'supplier', 'shipment', 'lines.material', 'lines.poLine.purchaseOrder', 'lines.shipmentLine'])->first();

        if ($receipt !== null) {
            return Response::structured($this->receiptDetail($receipt));
        }

        $issue = Issue::where('doc_no', $docNo)->with(['warehouse', 'division', 'lines.material', 'lines.machine', 'lines.product'])->first();

        if ($issue !== null) {
            return Response::structured($this->issueDetail($issue));
        }

        $transfer = Transfer::where('doc_no', $docNo)->with(['fromWarehouse', 'toWarehouse', 'lines.material'])->first();

        if ($transfer !== null) {
            return Response::structured($this->transferDetail($transfer));
        }

        $adjustment = Adjustment::where('doc_no', $docNo)->with(['warehouse', 'lines.material'])->first();

        if ($adjustment !== null) {
            return Response::structured($this->adjustmentDetail($adjustment));
        }

        return Response::error("Dokumen {$docNo} tidak ditemukan. Panggil list_my_drafts tanpa doc_no untuk melihat dokumen yang ada.");
    }

    /**
     * Kepala jawaban yang sama untuk semua jenis dokumen.
     *
     * @return array<string, mixed>
     */
    private function header(string $kind, Model $document, ?string $problem, string $route): array
    {
        return [
            'type' => $kind,
            'doc_no' => $document->doc_no,
            'status' => $this->value($document->status),
            'editable_by_claude' => $problem === null,
            'not_editable_reason' => $problem,
            'url' => route($route, ['document' => $document->id]),
            'doc_date' => $document->doc_date->toDateString(),
            'posted_at' => $document->posted_at?->toDateTimeString(),
            'void_reason' => $document->void_reason,
        ];
    }

    private function readOnlyReason(string $label): string
    {
        return "{$label} hanya bisa dibaca lewat Claude. Ubah atau batalkan langsung di ERP.";
    }

    /**
     * @return array<string, mixed>
     */
    private function orderDetail(PurchaseOrder $order, ?string $problem): array
    {
        return [
            ...$this->header('purchase_order', $order, $problem, 'trx.orders.edit'),
            'supplier' => $order->supplier->code,
            'contract_no' => $order->contract_no,
            'order_seq' => $order->order_seq,
            'etd_date' => $order->etd_date?->toDateString(),
            'currency' => $order->currency,
            'payment_terms' => $order->payment_terms,
            'lc_no' => $order->lc_no,
            'notes' => $order->notes,
            'total_ordered_kg' => round((float) $order->lines->sum('ordered_kg'), 3),
            'lines' => $order->lines->map(fn ($line): array => [
                'line_no' => $line->line_no,
                'division' => $line->division->code,
                'material' => $line->material->display_name,
                'ordered_kg' => round((float) $line->ordered_kg, 3),
                'unit_price_per_ton' => $line->unit_price_per_ton === null ? null : (float) $line->unit_price_per_ton,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function shipmentDetail(Shipment $shipment, ?string $problem): array
    {
        return [
            ...$this->header('shipment', $shipment, $problem, 'trx.shipments.edit'),
            'supplier' => $shipment->supplier->code,
            'shipment_ref' => $shipment->shipment_ref,
            'container_no' => $shipment->container_no,
            'vessel_name' => $shipment->vessel_name,
            'bl_no' => $shipment->bl_no,
            'customs_aju_no' => $shipment->customs_aju_no,
            'etd_date' => $shipment->etd_date?->toDateString(),
            'eta_date' => $shipment->eta_date?->toDateString(),
            'arrival_date' => $shipment->arrival_date?->toDateString(),
            'notes' => $shipment->notes,
            'total_packing_list_kg' => round((float) $shipment->lines->sum('packing_list_kg'), 3),
            'lines' => $shipment->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
                'line_no' => $index + 1,
                'contract' => $line->poLine->purchaseOrder->contract_no,
                'po_line' => $line->poLine->line_no,
                'division' => $line->poLine->division->code,
                'material' => $line->material->display_name,
                'warehouse' => $line->warehouse->code,
                'packing_list_kg' => round((float) $line->packing_list_kg, 3),
                'pieces' => $line->pieces,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function receiptDetail(Receipt $receipt): array
    {
        return [
            ...$this->header('receipt', $receipt, $this->readOnlyReason('Penerimaan'), 'trx.receipts.edit'),
            'warehouse' => $receipt->warehouse->code,
            'source' => $this->value($receipt->source),
            'supplier' => $receipt->supplier?->code,
            'shipment_ref' => $receipt->shipment?->shipment_ref,
            'delivery_note_no' => $receipt->delivery_note_no,
            'notes' => $receipt->notes,
            'total_received_kg' => round((float) $receipt->lines->sum('received_kg'), 3),
            'lines' => $receipt->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
                'line_no' => $index + 1,
                'material' => $line->material->display_name,
                'received_kg' => round((float) $line->received_kg, 3),
                'pieces' => $line->pieces,
                'quality' => $this->value($line->quality),
                'quality_note' => $line->quality_note,
                'contract' => $line->poLine?->purchaseOrder->contract_no,
                'po_line' => $line->poLine?->line_no,
                'packing_list_kg' => $line->shipmentLine === null ? null : round((float) $line->shipmentLine->packing_list_kg, 3),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function issueDetail(Issue $issue): array
    {
        return [
            ...$this->header('issue', $issue, $this->readOnlyReason('Pengeluaran'), 'trx.issues.edit'),
            'warehouse' => $issue->warehouse->code,
            'division' => $issue->division?->code,
            'shift' => $issue->shift,
            'notes' => $issue->notes,
            'total_issued_kg' => round((float) $issue->lines->sum('issued_kg'), 3),
            'lines' => $issue->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
                'line_no' => $index + 1,
                'material' => $line->material->display_name,
                'issued_kg' => round((float) $line->issued_kg, 3),
                'pieces' => $line->pieces,
                'machine' => $line->machine?->code,
                'product' => $line->product?->name,
                'component' => $this->value($line->component),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transferDetail(Transfer $transfer): array
    {
        return [
            ...$this->header('transfer', $transfer, $this->readOnlyReason('Transfer'), 'trx.transfers.edit'),
            'from_warehouse' => $transfer->fromWarehouse->code,
            'to_warehouse' => $transfer->toWarehouse->code,
            'notes' => $transfer->notes,
            'total_kg' => round((float) $transfer->lines->sum('qty_kg'), 3),
            'lines' => $transfer->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
                'line_no' => $index + 1,
                'material' => $line->material->display_name,
                'qty_kg' => round((float) $line->qty_kg, 3),
                'stock_status' => $this->value($line->stock_status),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function adjustmentDetail(Adjustment $adjustment): array
    {
        return [
            ...$this->header('adjustment', $adjustment, $this->readOnlyReason('Penyesuaian'), 'trx.adjustments.edit'),
            'warehouse' => $adjustment->warehouse->code,
            'adjustment_type' => $this->value($adjustment->type),
            'notes' => $adjustment->notes,
            'lines' => $adjustment->lines->sortBy('id')->values()->map(fn ($line, int $index): array => [
                'line_no' => $index + 1,
                'material' => $line->material->display_name,
                'stock_status' => $this->value($line->stock_status),
                'to_stock_status' => $this->value($line->to_stock_status),
                'system_kg' => $line->system_kg === null ? null : round((float) $line->system_kg, 3),
                'counted_kg' => $line->counted_kg === null ? null : round((float) $line->counted_kg, 3),
                'adjust_kg' => $line->adjust_kg === null ? null : round((float) $line->adjust_kg, 3),
                'reason' => $line->reason,
            ])->all(),
        ];
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(self::TYPES)->description('Jenis dokumen: purchase_order, shipment, receipt (penerimaan), issue (pengeluaran), transfer, adjustment (penyesuaian). Kosongkan untuk semua yang berlaku. Penerimaan, pengeluaran, transfer, dan penyesuaian hanya terbaca dengan scope "all".'),
            'scope' => $schema->string()->enum(self::SCOPES)->description('claude (bawaan): hanya draft order dan kiriman buatan Claude yang belum disentuh manusia. all: dokumen apa pun pembuatnya; hanya bisa dibaca.'),
            'status' => $schema->string()->enum(self::STATUSES)->description('Hanya berlaku dengan scope "all": draft (bawaan), posted (final), void (batal), atau all.'),
            'doc_no' => $schema->string()->description('Nomor dokumen, contoh "DRAFT-AB12CD34" atau nomor final. Bila diisi, yang tampil satu dokumen lengkap dengan semua barisnya.'),
        ];
    }
}
