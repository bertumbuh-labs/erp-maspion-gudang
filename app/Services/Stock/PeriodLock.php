<?php

namespace App\Services\Stock;

use App\Models\PeriodClosing;
use App\Models\Warehouse;
use App\Support\StockException;
use Carbon\CarbonInterface;

/**
 * Kunci periode untuk dokumen yang mengubah stok (docs 04 bagian 11).
 * PO dan kiriman tidak melewati kelas ini.
 */
class PeriodLock
{
    public function isClosed(int $warehouseId, CarbonInterface $date): bool
    {
        return PeriodClosing::query()
            ->where('warehouse_id', $warehouseId)
            ->where('period', $date->format('Y-m'))
            ->whereNull('reopened_at')
            ->exists();
    }

    /**
     * @param  list<int>  $warehouseIds
     */
    public function assertOpen(array $warehouseIds, CarbonInterface ...$dates): void
    {
        foreach (array_unique($warehouseIds) as $warehouseId) {
            foreach ($dates as $date) {
                if ($this->isClosed($warehouseId, $date)) {
                    $code = Warehouse::withTrashed()->whereKey($warehouseId)->value('code');

                    throw new StockException("Periode {$date->format('Y-m')} di gudang {$code} sudah dikunci. Dokumen tidak bisa dibuat, diubah, atau dibatalkan.");
                }
            }
        }
    }
}
