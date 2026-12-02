<?php

namespace App\Services;

use App\Support\SampleDashboardData;
use App\Support\StockEndurance;
use Carbon\CarbonImmutable;

/**
 * Sumber data dashboard.
 *
 * Tabel stok, order, penerimaan, dan pemakaian belum ada di phase 1. Selama itu,
 * data contoh hanya dipakai bila DASHBOARD_SAMPLE_DATA=true (lingkungan pengembangan).
 * Di luar itu semua bagian mengembalikan daftar kosong dan tampil sebagai halaman kosong.
 *
 * Saat tabel transaksi dibuat, ganti isi metode di bawah dengan query ke view `vw_`.
 * Bentuk data yang dikembalikan tidak berubah, jadi komponen tampilan tidak perlu disentuh.
 */
class DashboardData
{
    public function __construct(private readonly ?CarbonImmutable $now = null) {}

    public function now(): CarbonImmutable
    {
        return $this->now ?? CarbonImmutable::now();
    }

    /**
     * @return list<StockEndurance>
     */
    public function stockEndurance(string $warehouse = 'all', ?string $ownWarehouse = null): array
    {
        $rows = array_map(StockEndurance::fromArray(...), $this->sample()?->stockEndurance() ?? []);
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
        $rows = $this->filterByCode($this->sample()?->actionItems() ?? [], $warehouse, fn (array $row) => $row['warehouse']);

        $weight = ['critical' => 0, 'watch' => 1];
        usort($rows, fn (array $a, array $b) => [$weight[$a['level']] ?? 2, $a['days']] <=> [$weight[$b['level']] ?? 2, $b['days']]);

        return $rows;
    }

    /**
     * Kiriman yang dijadwalkan tiba dalam 30 hari, urut tanggal.
     *
     * @return list<array{date: CarbonImmutable, contract: string, supplier: string, warehouse: string, tons: float}>
     */
    public function arrivals(string $warehouse = 'all'): array
    {
        $now = $this->now();
        $rows = $this->filterByCode($this->sample()?->arrivals($now) ?? [], $warehouse, fn (array $row) => $row['warehouse']);

        $rows = array_filter($rows, fn (array $row) => $row['date']->betweenIncluded($now->startOfDay(), $now->addDays(30)->endOfDay()));
        usort($rows, fn (array $a, array $b) => $a['date'] <=> $b['date']);

        return array_values($rows);
    }

    /**
     * Pemakaian bulan berjalan dan rata-rata 12 bulan, per gudang (ton).
     *
     * @return list<array{code: string, current: float, average: float}>
     */
    public function usage(string $warehouse = 'all'): array
    {
        return $this->filterByCode($this->sample()?->usage() ?? [], $warehouse, fn (array $row) => $row['code']);
    }

    /**
     * Sisa order per kontrak.
     *
     * @return list<array{contract: string, supplier: string, warehouse: string, ordered_on: CarbonImmutable, ordered_t: float, received_t: float}>
     */
    public function contractBalances(string $warehouse = 'all'): array
    {
        $rows = $this->sample()?->contractBalances($this->now()) ?? [];

        return $this->filterByCode($rows, $warehouse, fn (array $row) => $row['warehouse']);
    }

    private function sample(): ?SampleDashboardData
    {
        return config('erp.dashboard_sample_data') ? new SampleDashboardData : null;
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
