<?php

namespace App\Services\Stock;

use App\Enums\DocumentType;
use App\Models\Warehouse;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Nomor dokumen final: {JENIS}-{GUDANG}-{YYMM}-{urut 4 digit} (docs 04 bagian 2).
 * Urutan diambil dari trx_document_counters dengan kunci baris, jadi tidak ada nomor kembar.
 * Panggil hanya di dalam transaksi finalisasi supaya tidak ada celah nomor.
 */
class DocumentNumbers
{
    public function next(DocumentType $type, ?int $warehouseId, CarbonInterface $date): string
    {
        $period = $date->format('ym');
        $warehouseId = $type->hasWarehouseInNumber() ? $warehouseId : null;

        $row = DB::selectOne(
            'INSERT INTO trx_document_counters (doc_type, warehouse_id, period, last_number, created_at, updated_at)
             VALUES (?, ?, ?, 1, now(), now())
             ON CONFLICT (doc_type, warehouse_id, period)
             DO UPDATE SET last_number = trx_document_counters.last_number + 1, updated_at = now()
             RETURNING last_number',
            [$type->value, $warehouseId, $period],
        );

        $parts = [$type->value];

        if ($warehouseId !== null) {
            $parts[] = Warehouse::withTrashed()->whereKey($warehouseId)->value('code');
        }

        $parts[] = $period;
        $parts[] = str_pad((string) $row->last_number, 4, '0', STR_PAD_LEFT);

        return implode('-', $parts);
    }
}
