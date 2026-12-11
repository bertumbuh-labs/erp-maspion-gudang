<?php

namespace App\Services\Stock;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Stok per gudang dan bahan dari view `vw_stock_runway` (docs 04 bagian 12). Dipakai halaman stok
 * dan ekspor PDF atau Excel supaya baris dan filternya selalu sama.
 */
class StockOverviewReport
{
    public const STATUSES = [
        'kritis' => ['critical', 'Kritis'],
        'waspada' => ['watch', 'Waspada'],
        'aman' => ['ok', 'Aman'],
        'riwayat_kurang' => ['neutral', 'Riwayat kurang'],
        'tidak_dihitung' => ['neutral', 'Tidak dihitung'],
    ];

    public function query(string $warehouse, string $status, bool $showEmpty, string $search): Builder
    {
        return DB::table('vw_stock_runway')
            ->select('vw_stock_runway.*')
            ->selectRaw('(SELECT m.weight_per_piece_kg FROM md_materials m WHERE m.id = vw_stock_runway.material_id) AS weight_per_piece_kg')
            ->when(ctype_digit($warehouse), fn (Builder $query) => $query->where('warehouse_id', (int) $warehouse))
            ->when(array_key_exists($status, self::STATUSES), fn (Builder $query) => $query->where('status', $status))
            ->when(! $showEmpty, fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('stock_good_kg', '!=', 0)->orWhere('stock_reject_kg', '!=', 0)->orWhere('open_order_kg', '>', 0)))
            ->when(trim($search) !== '', function (Builder $query) use ($search): void {
                foreach (preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                    $like = '%'.$token.'%';
                    $query->where(fn (Builder $inner) => $inner->where('material_code', 'ilike', $like)->orWhere('material_name', 'ilike', $like));
                }
            })
            ->orderBy('warehouse_code')->orderBy('material_code');
    }
}
