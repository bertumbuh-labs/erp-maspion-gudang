<?php

namespace App\Services;

use App\Support\StockEndurance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sumber data dashboard, dibaca dari view `vw_` (docs 04 bagian 12).
 *
 * Status stok, titik order ulang, dan rata-rata pemakaian tidak dihitung ulang di sini.
 * Semuanya diambil dari `vw_stock_runway` supaya angkanya sama dengan halaman Stok dan konektor MCP.
 * Semua bobot di view dalam kg, dashboard menampilkannya dalam ton.
 */
class DashboardData
{
    private const ALERT_TEXT = [
        'minus' => 'Stok minus',
        'di_bawah_buffer' => 'Di bawah buffer',
        'lewat_titik_order' => 'Lewat titik order ulang',
        'mendekati_titik_order' => 'Mendekati titik order ulang',
    ];

    public function __construct(private readonly ?CarbonImmutable $now = null) {}

    public function now(): CarbonImmutable
    {
        return $this->now ?? CarbonImmutable::now();
    }

    /**
     * Daya tahan per gudang. Gudang yang punya data tapi belum bisa dihitung (stok awal atau
     * riwayat pemakaian 3 bulan belum ada) tetap tampil sebagai baris "belum cukup data".
     *
     * @return list<StockEndurance>
     */
    public function stockEndurance(string $warehouse = 'all', ?string $ownWarehouse = null): array
    {
        $computed = DB::table('vw_stock_runway_warehouse')->get()->keyBy('warehouse_code');

        $onOrder = DB::table('vw_open_orders as o')
            ->join('vw_stock_runway as r', fn ($join) => $join->on('r.warehouse_id', '=', 'o.warehouse_id')->on('r.material_id', '=', 'o.material_id'))
            ->whereIn('r.status', ['aman', 'waspada', 'kritis'])
            ->where('o.open_kg', '>', 0)
            ->groupBy('o.warehouse_code', 'o.supplier_code')
            ->selectRaw('o.warehouse_code, o.supplier_code, SUM(o.open_kg) as open_kg')
            ->orderByDesc('open_kg')
            ->get()
            ->groupBy('warehouse_code');

        $rows = DB::table('vw_stock_runway as r')
            ->join('md_warehouses as w', 'w.id', '=', 'r.warehouse_id')
            ->where('w.is_active', true)
            ->distinct()
            ->orderBy('w.code')
            ->get(['w.code', 'w.name'])
            ->map(function ($warehouseRow) use ($computed, $onOrder) {
                $row = $computed->get($warehouseRow->code);

                if ($row === null || (float) $row->avg_monthly_kg <= 0) {
                    return new StockEndurance(code: $warehouseRow->code, name: $warehouseRow->name, stockTons: 0, onOrderTons: 0, avgMonthlyTons: 0, reorderMonths: 0, hasStock: false);
                }

                return StockEndurance::fromArray([
                    'code' => $warehouseRow->code,
                    'name' => $warehouseRow->name,
                    'stock_t' => $row->stock_good_kg / 1000,
                    'on_order_t' => $row->open_order_kg / 1000,
                    'avg_monthly_t' => $row->avg_monthly_kg / 1000,
                    'reorder_months' => $row->reorder_point_kg / $row->avg_monthly_kg,
                    'status' => $row->status,
                    'on_order' => ($onOrder->get($warehouseRow->code) ?? collect())
                        ->map(fn ($order) => ['supplier' => $order->supplier_code, 'tons' => $order->open_kg / 1000])
                        ->values()
                        ->all(),
                ]);
            })
            ->all();

        $rows = $this->filterByCode($rows, $warehouse, fn (StockEndurance $row) => $row->code);

        // Gudang milik user tampil lebih dulu, gudang lain tetap terlihat.
        usort($rows, fn (StockEndurance $a, StockEndurance $b) => [$a->code !== $ownWarehouse] <=> [$b->code !== $ownWarehouse]);

        return $rows;
    }

    /**
     * Ukuran yang perlu tindakan: kritis dulu, lalu waspada.
     *
     * @return list<array{size: string, warehouse: string, issue: string, level: string, stock_t: float, days: int}>
     */
    public function actionItems(string $warehouse = 'all'): array
    {
        $rows = DB::table('vw_reorder_alert')
            ->when($warehouse !== 'all' && $warehouse !== '', fn ($query) => $query->where('warehouse_code', $warehouse))
            ->get()
            ->map(function ($row): array {
                $stockKg = (float) $row->stock_good_kg;
                $dailyKg = (float) $row->avg_monthly_kg / 30;

                return [
                    'size' => $row->material_name,
                    'warehouse' => $row->warehouse_code,
                    'issue' => self::ALERT_TEXT[$row->alert_reason] ?? 'Perlu ditinjau',
                    'level' => $row->status === 'kritis' ? 'critical' : 'watch',
                    'stock_t' => $stockKg / 1000,
                    'days' => $stockKg > 0 && $dailyKg > 0 ? (int) floor($stockKg / $dailyKg) : 0,
                ];
            })
            ->all();

        $weight = ['critical' => 0, 'watch' => 1];
        usort($rows, fn (array $a, array $b) => [$weight[$a['level']] ?? 2, $a['days'], $a['size']] <=> [$weight[$b['level']] ?? 2, $b['days'], $b['size']]);

        return $rows;
    }

    /**
     * Kiriman yang belum diterima dan dijadwalkan tiba dalam 30 hari, urut tanggal. Kiriman yang
     * tanggalnya sudah lewat tetap tampil dengan penanda `overdue`, karena barangnya belum masuk gudang.
     *
     * @return list<array{date: CarbonImmutable, contract: string, supplier: string, warehouse: string, tons: float, overdue: bool}>
     */
    public function arrivals(string $warehouse = 'all'): array
    {
        $today = $this->now()->startOfDay();

        $rows = DB::table('vw_incoming')
            ->when($warehouse !== 'all' && $warehouse !== '', fn ($query) => $query->where('warehouse_code', $warehouse))
            ->groupByRaw('COALESCE(arrival_date, eta_date), COALESCE(contract_no, doc_no), supplier_code, warehouse_code')
            ->selectRaw('COALESCE(arrival_date, eta_date) as due_date, COALESCE(contract_no, doc_no) as contract, supplier_code, warehouse_code, SUM(remaining_kg) as remaining_kg')
            ->get()
            ->map(function ($row) use ($today): array {
                $date = CarbonImmutable::parse($row->due_date)->startOfDay();

                return [
                    'date' => $date,
                    'contract' => $row->contract,
                    'supplier' => $row->supplier_code,
                    'warehouse' => $row->warehouse_code,
                    'tons' => $row->remaining_kg / 1000,
                    'overdue' => $date->lessThan($today),
                ];
            })
            ->filter(fn (array $row) => $row['date']->lessThanOrEqualTo($today->addDays(30)))
            ->sortBy([['date', 'asc'], ['contract', 'asc'], ['warehouse', 'asc']])
            ->values()
            ->all();

        return $rows;
    }

    /**
     * Pemakaian bulan berjalan dan rata-rata 12 bulan sebelumnya, per gudang (ton).
     *
     * Pemakaian bulan berjalan adalah pemakaian dikurangi retur bahan yang sama. Rata-ratanya
     * memakai angka `vw_stock_runway` (buku stok ditambah riwayat sebelum go-live), jadi sama
     * dengan pembagi yang dipakai untuk daya tahan stok.
     *
     * @return list<array{code: string, current: float, average: float}>
     */
    public function usage(string $warehouse = 'all'): array
    {
        $current = DB::table('vw_monthly_usage')
            ->where('period', $this->now()->format('Y-m'))
            ->groupBy('warehouse_code')
            ->selectRaw('warehouse_code, SUM(used_kg) as used_kg')
            ->pluck('used_kg', 'warehouse_code');

        $average = DB::table('vw_stock_runway')
            ->groupBy('warehouse_code')
            ->selectRaw('warehouse_code, COALESCE(SUM(avg_monthly_kg), 0) as avg_kg')
            ->pluck('avg_kg', 'warehouse_code');

        $rows = Collection::make($current->keys()->merge($average->keys())->unique()->sort()->values())
            ->map(fn (string $code): array => [
                'code' => $code,
                'current' => max(0.0, (float) ($current[$code] ?? 0)) / 1000,
                'average' => (float) ($average[$code] ?? 0) / 1000,
            ])
            ->filter(fn (array $row) => $row['current'] > 0 || $row['average'] > 0)
            ->values()
            ->all();

        return $this->filterByCode($rows, $warehouse, fn (array $row) => $row['code']);
    }

    /**
     * Sisa order per kontrak dan gudang. Baris yang ditutup kurang dipotong dari jumlah order,
     * dan kelebihan terima di satu baris tidak menutupi sisa baris lain.
     *
     * @return list<array{contract: string, supplier: string, warehouse: string, ordered_on: CarbonImmutable, ordered_t: float, received_t: float, remaining_t: float}>
     */
    public function contractBalances(string $warehouse = 'all'): array
    {
        return DB::table('vw_open_orders')
            ->when($warehouse !== 'all' && $warehouse !== '', fn ($query) => $query->where('warehouse_code', $warehouse))
            ->groupByRaw('COALESCE(contract_no, doc_no), supplier_code, warehouse_code')
            ->havingRaw('SUM(GREATEST(open_kg, 0)) > 0')
            ->selectRaw(<<<'SQL'
                COALESCE(contract_no, doc_no) as contract, supplier_code, warehouse_code,
                MIN(order_date) as ordered_on,
                SUM(ordered_kg - closed_short_kg) as ordered_kg,
                SUM(received_before_golive_kg + received_kg) as received_kg,
                SUM(GREATEST(open_kg, 0)) as remaining_kg
            SQL)
            ->get()
            ->map(fn ($row): array => [
                'contract' => $row->contract,
                'supplier' => $row->supplier_code,
                'warehouse' => $row->warehouse_code,
                'ordered_on' => CarbonImmutable::parse($row->ordered_on),
                'ordered_t' => $row->ordered_kg / 1000,
                'received_t' => $row->received_kg / 1000,
                'remaining_t' => $row->remaining_kg / 1000,
            ])
            ->all();
    }

    /**
     * @template T
     *
     * @param  list<T>  $rows
     * @param  callable(T): string  $codeOf
     * @return list<T>
     */
    private function filterByCode(array $rows, string $warehouse, callable $codeOf): array
    {
        if ($warehouse === 'all' || $warehouse === '') {
            return array_values($rows);
        }

        return array_values(array_filter($rows, fn ($row) => $codeOf($row) === $warehouse));
    }
}
