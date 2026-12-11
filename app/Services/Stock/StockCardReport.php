<?php

namespace App\Services\Stock;

use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Models\Adjustment;
use App\Models\AdjustmentLine;
use App\Models\Conversion;
use App\Models\Issue;
use App\Models\ProductionReturn;
use App\Models\ProductionReturnLine;
use App\Models\Receipt;
use App\Models\Transfer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kartu stok satu bahan di satu gudang (docs 04 bagian 13): saldo awal, gerakan dengan saldo berjalan,
 * dan saldo akhir. Dipakai halaman kartu stok dan ekspor PDF atau Excel supaya angkanya selalu sama.
 */
class StockCardReport
{
    public const MAX_ROWS = 500;

    /**
     * @return array{opening: float, rows: Collection<int, array<string, mixed>>, closing: float, closingByStatus: array<string, float>, truncated: bool}
     */
    public function build(int $warehouseId, int $materialId, string $stockStatus, string $from, string $to): array
    {
        $base = fn () => DB::table('trx_stock_ledger')
            ->where('warehouse_id', $warehouseId)
            ->where('material_id', $materialId)
            ->when($stockStatus !== 'all', fn ($query) => $query->where('stock_status', $stockStatus));

        $opening = filled($from) ? (float) $base()->where('txn_date', '<', $from)->sum('qty_kg') : 0.0;

        $entries = $base()
            ->when(filled($from), fn ($query) => $query->where('txn_date', '>=', $from))
            ->when(filled($to), fn ($query) => $query->where('txn_date', '<=', $to))
            ->orderBy('txn_date')->orderBy('id')
            ->get(['id', 'txn_date', 'ref_doc_no', 'ref_table', 'ref_line_id', 'movement_type', 'stock_status', 'qty_kg', 'is_reversal']);

        $truncated = $entries->count() > self::MAX_ROWS;

        if ($truncated) {
            $skipped = $entries->slice(0, $entries->count() - self::MAX_ROWS);
            $opening += (float) $skipped->sum('qty_kg');
            $entries = $entries->slice(-self::MAX_ROWS);
        }

        $links = $this->documentLinks($entries->pluck('ref_doc_no')->unique()->all());
        $notes = $this->notes($entries);
        $running = $opening;

        $rows = $entries->values()->map(function (object $entry) use (&$running, $links, $notes): array {
            $qty = (float) $entry->qty_kg;
            $running += $qty;

            return [
                'date' => $entry->txn_date,
                'doc_no' => $entry->ref_doc_no,
                'url' => $links[$entry->ref_doc_no] ?? null,
                'type' => MovementType::from($entry->movement_type)->label(),
                'reversal' => (bool) $entry->is_reversal,
                'status' => StockStatus::from($entry->stock_status)->label(),
                'note' => $notes[$entry->id] ?? null,
                'in' => $qty > 0 ? $qty : null,
                'out' => $qty < 0 ? -$qty : null,
                'balance' => $running,
            ];
        });

        $closingByStatus = DB::table('trx_stock_ledger')
            ->where('warehouse_id', $warehouseId)
            ->where('material_id', $materialId)
            ->when(filled($to), fn ($query) => $query->where('txn_date', '<=', $to))
            ->groupBy('stock_status')
            ->selectRaw('stock_status, SUM(qty_kg) AS qty_kg')
            ->pluck('qty_kg', 'stock_status')
            ->map(fn ($qty) => (float) $qty)
            ->all();

        return [
            'opening' => $opening,
            'rows' => $rows,
            'closing' => $running,
            'closingByStatus' => ['good' => $closingByStatus['good'] ?? 0.0, 'reject' => $closingByStatus['reject'] ?? 0.0],
            'truncated' => $truncated,
        ];
    }

    /**
     * Keterangan per gerakan: sumber penerimaan, divisi, gudang lawan transfer, jenis penyesuaian,
     * dan bahan asal atau hasil. Kunci hasilnya adalah id buku stok.
     *
     * @param  Collection<int, object>  $entries
     * @return array<int, string>
     */
    private function notes(Collection $entries): array
    {
        $docNos = fn (string $prefix) => $entries->pluck('ref_doc_no')->unique()->filter(fn (string $number) => str_starts_with($number, $prefix))->values()->all();
        $lineIds = fn (string $table) => $entries->where('ref_table', $table)->pluck('ref_line_id')->filter()->unique()->values()->all();

        $receipts = Receipt::query()->with(['supplier:id,code', 'shipment:id,shipment_ref'])->whereIn('doc_no', $docNos('GR-'))->get()->keyBy('doc_no');
        $issues = Issue::query()->with('division:id,code')->whereIn('doc_no', $docNos('IS-'))->get()->keyBy('doc_no');
        $transfers = Transfer::query()->with(['fromWarehouse:id,code', 'toWarehouse:id,code'])->whereIn('doc_no', $docNos('TRF-'))->get()->keyBy('doc_no');
        $adjustments = Adjustment::query()->whereIn('doc_no', $docNos('ADJ-'))->get()->keyBy('doc_no');
        $adjustmentLines = AdjustmentLine::query()->whereIn('id', $lineIds('trx_adjustment_lines'))->get()->keyBy('id');
        $returns = ProductionReturn::query()->with('division:id,code')->whereIn('doc_no', $docNos('RET-'))->get()->keyBy('doc_no');
        $returnLines = ProductionReturnLine::query()->with('issuedMaterial:id,display_name')->whereIn('id', $lineIds('trx_production_return_lines'))->get()->keyBy('id');
        $conversions = Conversion::query()->with('sourceMaterial:id,display_name')->whereIn('doc_no', $docNos('CNV-'))->get()->keyBy('doc_no');

        $notes = [];

        foreach ($entries as $entry) {
            $parts = match ($entry->ref_table) {
                'trx_receipt_lines' => $this->receiptNote($receipts->get($entry->ref_doc_no)),
                'trx_issue_lines' => array_filter([($divisionCode = $issues->get($entry->ref_doc_no)?->division?->code) ? 'Divisi '.$divisionCode : null]),
                'trx_transfer_lines' => $this->transferNote($transfers->get($entry->ref_doc_no), $entry->movement_type),
                'trx_adjustment_lines' => array_filter([
                    $adjustments->get($entry->ref_doc_no)?->type->label(),
                    $adjustmentLines->get($entry->ref_line_id)?->reason,
                ]),
                'trx_production_return_lines' => $this->returnNote($returns->get($entry->ref_doc_no), $returnLines->get($entry->ref_line_id)),
                'trx_conversions' => ['Diplong menjadi bahan hasil'],
                'trx_conversion_lines' => array_filter([($sourceName = $conversions->get($entry->ref_doc_no)?->sourceMaterial?->display_name) ? 'Hasil dari '.$sourceName : null]),
                default => [],
            };

            if ($parts !== []) {
                $notes[$entry->id] = implode(' · ', $parts);
            }
        }

        return $notes;
    }

    /** @return list<string> */
    private function receiptNote(?Receipt $receipt): array
    {
        if ($receipt === null) {
            return [];
        }

        return array_values(array_filter([
            $receipt->source->label(),
            $receipt->supplier?->code,
            $receipt->shipment?->shipment_ref,
        ]));
    }

    /** @return list<string> */
    private function transferNote(?Transfer $transfer, string $movementType): array
    {
        if ($transfer === null) {
            return [];
        }

        return $movementType === MovementType::TransferOut->value
            ? ['Ke '.$transfer->toWarehouse->code]
            : ['Dari '.$transfer->fromWarehouse->code];
    }

    /** @return list<string> */
    private function returnNote(?ProductionReturn $return, ?ProductionReturnLine $line): array
    {
        if ($return === null || $line === null) {
            return [];
        }

        return array_values(array_filter([
            $return->division ? 'Divisi '.$return->division->code : null,
            $line->issued_material_id === $line->material_id
                ? ($line->offsetsUsage() ? 'Bahan sama, mengurangi pemakaian' : 'Bahan sama, kondisi reject')
                : 'Dikeluarkan sebagai '.$line->issuedMaterial->display_name,
        ]));
    }

    /**
     * @param  list<string>  $docNos
     * @return array<string, string>
     */
    private function documentLinks(array $docNos): array
    {
        $sources = [
            'GR-' => [Receipt::class, 'trx.receipts.edit'],
            'IS-' => [Issue::class, 'trx.issues.edit'],
            'TRF-' => [Transfer::class, 'trx.transfers.edit'],
            'ADJ-' => [Adjustment::class, 'trx.adjustments.edit'],
            'RET-' => [ProductionReturn::class, 'trx.returns.edit'],
            'CNV-' => [Conversion::class, 'trx.conversions.edit'],
        ];

        $links = [];

        foreach ($sources as $prefix => [$model, $route]) {
            $numbers = array_values(array_filter($docNos, fn (string $number) => str_starts_with($number, $prefix)));

            if ($numbers === []) {
                continue;
            }

            foreach ($model::query()->whereIn('doc_no', $numbers)->get(['id', 'doc_no']) as $document) {
                $links[$document->doc_no] = route($route, $document->id);
            }
        }

        return $links;
    }
}
