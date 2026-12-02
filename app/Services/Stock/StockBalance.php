<?php

namespace App\Services\Stock;

use App\Enums\StockStatus;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Saldo stok dari buku stok, satu-satunya sumber stok (docs 04 bagian 9).
 */
class StockBalance
{
    public function current(int $warehouseId, int $materialId, StockStatus $status): float
    {
        return (float) DB::table('trx_stock_ledger')
            ->where('warehouse_id', $warehouseId)
            ->where('material_id', $materialId)
            ->where('stock_status', $status->value)
            ->sum('qty_kg');
    }

    /** Saldo sampai akhir tanggal tertentu (termasuk). */
    public function balanceAt(int $warehouseId, int $materialId, StockStatus $status, CarbonInterface $date): float
    {
        return (float) DB::table('trx_stock_ledger')
            ->where('warehouse_id', $warehouseId)
            ->where('material_id', $materialId)
            ->where('stock_status', $status->value)
            ->where('txn_date', '<=', $date->toDateString())
            ->sum('qty_kg');
    }

    /**
     * Tanggal pertama sejak `$from` di mana saldo berjalan menjadi minus, atau null bila tidak ada.
     * Pengecekan di setiap tanggal, bukan hanya saldo hari ini (docs 04 bagian 2).
     *
     * @return array{date: string, balance: float}|null
     */
    public function firstNegative(int $warehouseId, int $materialId, StockStatus $status, string $from): ?array
    {
        $row = DB::selectOne(
            'SELECT txn_date, running FROM (
                SELECT txn_date, SUM(SUM(qty_kg)) OVER (ORDER BY txn_date) AS running
                FROM trx_stock_ledger
                WHERE warehouse_id = ? AND material_id = ? AND stock_status = ?
                GROUP BY txn_date
             ) balances
             WHERE txn_date >= ? AND running < 0
             ORDER BY txn_date
             LIMIT 1',
            [$warehouseId, $materialId, $status->value, $from],
        );

        return $row === null ? null : ['date' => $row->txn_date, 'balance' => (float) $row->running];
    }
}
