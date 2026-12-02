<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * DATA CONTOH untuk dashboard phase 1.
 *
 * Seluruh angka, kontrak, dan supplier di sini fiktif. Hanya dipakai bila
 * DASHBOARD_SAMPLE_DATA=true dan tidak boleh menyala di produksi
 * (docs 02 bagian 6 butir 12). Hapus berkas ini setelah tabel transaksi ada.
 */
final class SampleDashboardData
{
    /**
     * @return list<array<string, mixed>>
     */
    public function stockEndurance(): array
    {
        return [
            [
                'code' => 'AA', 'name' => 'Gudang Bahan AA',
                'stock_t' => 1030.0, 'on_order_t' => 374.0, 'avg_monthly_t' => 312.0, 'reorder_months' => 4.0,
                'on_order' => [['supplier' => 'YOTO', 'tons' => 254.0], ['supplier' => 'HUAFON', 'tons' => 120.0]],
            ],
            [
                'code' => 'A3', 'name' => 'Gudang Bahan A3',
                'stock_t' => 1480.0, 'on_order_t' => 650.0, 'avg_monthly_t' => 304.3, 'reorder_months' => 4.0,
                'on_order' => [['supplier' => 'YOTO', 'tons' => 650.0]],
            ],
            [
                'code' => 'BLG', 'name' => 'Gudang Bahan BLG',
                'stock_t' => 420.0, 'on_order_t' => 85.0, 'avg_monthly_t' => 157.8, 'reorder_months' => 3.5,
                'on_order' => [['supplier' => 'HUAFON', 'tons' => 85.0]],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function actionItems(): array
    {
        return [
            ['size' => 'CC 0,50 × 460 · 1100 H0', 'warehouse' => 'AA', 'issue' => 'Stok minus', 'level' => 'critical', 'stock_t' => -1.2, 'days' => 0],
            ['size' => 'CC 0,60 × 500 · 1100 H0', 'warehouse' => 'BLG', 'issue' => 'Di bawah buffer', 'level' => 'critical', 'stock_t' => 3.4, 'days' => 4],
            ['size' => 'CC 0,80 × 410 · 3003 H0', 'warehouse' => 'AA', 'issue' => 'Lewat titik order ulang', 'level' => 'critical', 'stock_t' => 8.9, 'days' => 9],
            ['size' => 'CC 0,70 × 380 · 1100 H0', 'warehouse' => 'A3', 'issue' => 'Lewat titik order ulang', 'level' => 'critical', 'stock_t' => 12.6, 'days' => 14],
            ['size' => 'CC 1,00 × 520 · 1050 H0', 'warehouse' => 'BLG', 'issue' => 'Mendekati titik order ulang', 'level' => 'watch', 'stock_t' => 21.3, 'days' => 22],
            ['size' => 'CC 0,90 × 450 · 3003 H0', 'warehouse' => 'AA', 'issue' => 'Mendekati titik order ulang', 'level' => 'watch', 'stock_t' => 26.8, 'days' => 27],
            ['size' => 'CC 0,55 × 430 · 1100 H0', 'warehouse' => 'A3', 'issue' => 'Mendekati titik order ulang', 'level' => 'watch', 'stock_t' => 31.0, 'days' => 33],
            ['size' => 'CC 1,20 × 600 · 1050 H0', 'warehouse' => 'AA', 'issue' => 'Mendekati titik order ulang', 'level' => 'watch', 'stock_t' => 38.2, 'days' => 41],
            ['size' => 'CC 0,65 × 470 · 1100 H0', 'warehouse' => 'BLG', 'issue' => 'Mendekati titik order ulang', 'level' => 'watch', 'stock_t' => 44.5, 'days' => 48],
            ['size' => 'CC 0,75 × 400 · 3003 H0', 'warehouse' => 'A3', 'issue' => 'Mendekati titik order ulang', 'level' => 'watch', 'stock_t' => 47.1, 'days' => 52],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function arrivals(CarbonImmutable $now): array
    {
        return [
            ['date' => $now->addDays(3), 'contract' => 'SLPT260915-3', 'supplier' => 'YOTO', 'warehouse' => 'AA', 'tons' => 25.4],
            ['date' => $now->addDays(3), 'contract' => 'SLPT260915-3', 'supplier' => 'YOTO', 'warehouse' => 'A3', 'tons' => 24.8],
            ['date' => $now->addDays(9), 'contract' => 'SLPT261002-1', 'supplier' => 'HUAFON', 'warehouse' => 'BLG', 'tons' => 85.0],
            ['date' => $now->addDays(15), 'contract' => 'SLPT261010-2', 'supplier' => 'YOTO', 'warehouse' => 'AA', 'tons' => 120.0],
            ['date' => $now->addDays(24), 'contract' => 'SLPT261021-1', 'supplier' => 'HUAFON', 'warehouse' => 'A3', 'tons' => 150.5],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function usage(): array
    {
        return [
            ['code' => 'AA', 'current' => 282.9, 'average' => 317.8],
            ['code' => 'A3', 'current' => 301.2, 'average' => 304.3],
            ['code' => 'BLG', 'current' => 171.4, 'average' => 157.8],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function contractBalances(CarbonImmutable $now): array
    {
        return [
            ['contract' => 'SLPT260915-3', 'supplier' => 'YOTO', 'warehouse' => 'AA', 'ordered_on' => $now->subDays(70), 'ordered_t' => 400.0, 'received_t' => 220.0],
            ['contract' => 'SLPT261002-1', 'supplier' => 'HUAFON', 'warehouse' => 'BLG', 'ordered_on' => $now->subDays(52), 'ordered_t' => 300.0, 'received_t' => 215.0],
            ['contract' => 'SLPT261010-2', 'supplier' => 'YOTO', 'warehouse' => 'AA', 'ordered_on' => $now->subDays(40), 'ordered_t' => 500.0, 'received_t' => 380.0],
            ['contract' => 'SLPT261021-1', 'supplier' => 'HUAFON', 'warehouse' => 'A3', 'ordered_on' => $now->subDays(29), 'ordered_t' => 650.0, 'received_t' => 499.5],
        ];
    }
}
