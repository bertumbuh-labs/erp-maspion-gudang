<?php

namespace App\Mcp\Tools\Tulis;

use App\Mcp\Tools\GudangTool;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Services\Orders\PurchaseOrderDrafts;
use App\Services\Orders\ShipmentDrafts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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
#[Description('Daftar draft order (PO) dan draft kiriman buatan Claude yang belum disentuh manusia di ERP, lengkap dengan nomor draft dan tautannya. Pakai ini bila lupa nomor draft sebelum update_*_draft atau delete_draft. Isi doc_no untuk melihat satu dokumen secara lengkap (header dan semua baris, termasuk apakah Claude masih boleh mengubahnya), misalnya untuk mencocokkannya dengan PDF sumber dan melaporkan selisihnya. Hanya super user dan administrator.')]
class DaftarDraftTool extends GudangTool
{
    public const PERMISSION = 'mcp.write';

    private const TYPES = ['purchase_order', 'shipment'];

    private const MAX_DRAFTS = 50;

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
            'doc_no' => ['nullable', 'string', 'max:30'],
        ], [
            'type.in' => "Jenis ':input' tidak dikenal. Pilihan: ".implode(', ', self::TYPES).'.',
        ]);

        if (filled($data['doc_no'] ?? null)) {
            return $this->detail(trim($data['doc_no']), $orderDrafts, $shipmentDrafts);
        }

        $type = filled($data['type'] ?? null) ? $data['type'] : null;
        $drafts = collect();

        if ($type !== 'shipment') {
            $drafts = $drafts->concat(PurchaseOrder::query()
                ->where('status', 'draft')->where('mcp_draft', true)
                ->with(['supplier:id,code', 'creator:id,name'])
                ->withCount('lines')->withSum('lines', 'ordered_kg')
                ->latest('id')->limit(self::MAX_DRAFTS)->get()
                ->map(fn (PurchaseOrder $order): array => $this->summary('purchase_order', $order, $order->contract_no, (float) $order->lines_sum_ordered_kg, 'trx.orders.edit')));
        }

        if ($type !== 'purchase_order') {
            $drafts = $drafts->concat(Shipment::query()
                ->where('status', 'draft')->where('mcp_draft', true)
                ->with(['supplier:id,code', 'creator:id,name'])
                ->withCount('lines')->withSum('lines', 'packing_list_kg')
                ->latest('id')->limit(self::MAX_DRAFTS)->get()
                ->map(fn (Shipment $shipment): array => $this->summary('shipment', $shipment, $shipment->shipment_ref, (float) $shipment->lines_sum_packing_list_kg, 'trx.shipments.edit')));
        }

        $drafts = $drafts->sortByDesc('created_at')->values();

        return Response::structured([
            'summary' => $drafts->isEmpty()
                ? 'Tidak ada draft buatan Claude yang masih menunggu. Draft yang sudah disimpan manusia di ERP tidak ikut terdaftar.'
                : $drafts->count().' draft buatan Claude menunggu pemeriksaan manusia di ERP.',
            'total_drafts' => $drafts->count(),
            'drafts' => $drafts->take(self::MAX_DRAFTS * 2)->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(string $type, Model $document, string $reference, float $totalKg, string $route): array
    {
        return [
            'type' => $type,
            'doc_no' => $document->doc_no,
            'reference' => $reference,
            'supplier' => $document->supplier->code,
            'doc_date' => $document->doc_date->toDateString(),
            'lines' => (int) $document->lines_count,
            'total_kg' => round($totalKg, 3),
            'created_at' => $document->created_at->toDateTimeString(),
            'created_by' => $document->creator?->name,
            'url' => route($route, ['document' => $document->id]),
        ];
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

        return Response::error("Dokumen {$docNo} tidak ditemukan. Panggil list_my_drafts tanpa doc_no untuk melihat draft yang ada.");
    }

    /**
     * @return array<string, mixed>
     */
    private function orderDetail(PurchaseOrder $order, ?string $problem): array
    {
        return [
            'type' => 'purchase_order',
            'doc_no' => $order->doc_no,
            'status' => $order->status->value,
            'editable_by_claude' => $problem === null,
            'not_editable_reason' => $problem,
            'url' => route('trx.orders.edit', ['document' => $order->id]),
            'supplier' => $order->supplier->code,
            'contract_no' => $order->contract_no,
            'order_seq' => $order->order_seq,
            'doc_date' => $order->doc_date->toDateString(),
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
            'type' => 'shipment',
            'doc_no' => $shipment->doc_no,
            'status' => $shipment->status->value,
            'editable_by_claude' => $problem === null,
            'not_editable_reason' => $problem,
            'url' => route('trx.shipments.edit', ['document' => $shipment->id]),
            'supplier' => $shipment->supplier->code,
            'shipment_ref' => $shipment->shipment_ref,
            'container_no' => $shipment->container_no,
            'bl_no' => $shipment->bl_no,
            'customs_aju_no' => $shipment->customs_aju_no,
            'doc_date' => $shipment->doc_date->toDateString(),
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
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(self::TYPES)->description('Tampilkan hanya draft order (purchase_order) atau hanya draft kiriman (shipment). Kosongkan untuk keduanya.'),
            'doc_no' => $schema->string()->description('Nomor draft, contoh "DRAFT-AB12CD34". Bila diisi, yang tampil satu dokumen lengkap dengan semua barisnya.'),
        ];
    }
}
