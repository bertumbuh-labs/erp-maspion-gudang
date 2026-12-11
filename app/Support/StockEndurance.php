<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Daya tahan stok satu gudang, dalam bulan pemakaian.
 *
 *   bulan = (stok + sisa order) / pemakaian rata-rata per bulan
 *
 * Status (aman, waspada, kritis) datang dari `vw_stock_runway_warehouse`, satu aturan yang sama
 * dengan halaman Stok dan konektor MCP. Bila status tidak diberikan, dipakai aturan cadangan:
 * di bawah titik order ulang kritis, kurang dari 1 bulan di atasnya waspada, selain itu aman.
 */
final class StockEndurance
{
    public const WATCH_MARGIN_MONTHS = 1.0;

    /**
     * @param  list<array{supplier: string, tons: float}>  $onOrder
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly float $stockTons,
        public readonly float $onOrderTons,
        public readonly float $avgMonthlyTons,
        public readonly float $reorderMonths,
        public readonly array $onOrder = [],
        public readonly bool $hasStock = true,
        public readonly ?string $status = null,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            code: $row['code'],
            name: $row['name'] ?? $row['code'],
            stockTons: (float) ($row['stock_t'] ?? 0),
            onOrderTons: (float) ($row['on_order_t'] ?? 0),
            avgMonthlyTons: (float) ($row['avg_monthly_t'] ?? 0),
            reorderMonths: (float) ($row['reorder_months'] ?? 0),
            onOrder: $row['on_order'] ?? [],
            hasStock: (bool) ($row['has_stock'] ?? true),
            status: $row['status'] ?? null,
        );
    }

    public function isKnown(): bool
    {
        return $this->hasStock && $this->avgMonthlyTons > 0;
    }

    public function months(): ?float
    {
        return $this->isKnown() ? ($this->stockTons + $this->onOrderTons) / $this->avgMonthlyTons : null;
    }

    public function stockMonths(): float
    {
        return $this->isKnown() ? max(0.0, $this->stockTons / $this->avgMonthlyTons) : 0.0;
    }

    public function onOrderMonths(): float
    {
        return $this->isKnown() ? max(0.0, $this->onOrderTons / $this->avgMonthlyTons) : 0.0;
    }

    /**
     * @return 'ok'|'watch'|'critical'|'unknown'
     */
    public function level(): string
    {
        $months = $this->months();

        return match (true) {
            $months === null => 'unknown',
            $this->status === 'kritis' => 'critical',
            $this->status === 'waspada' => 'watch',
            $this->status === 'aman' => 'ok',
            $months < $this->reorderMonths => 'critical',
            $months < $this->reorderMonths + self::WATCH_MARGIN_MONTHS => 'watch',
            default => 'ok',
        };
    }

    public function statusText(CarbonInterface $now): string
    {
        return match ($this->level()) {
            'unknown' => 'Data belum cukup',
            'critical' => 'Order sekarang',
            'watch' => 'Mulai order ±'.Fmt::monthYear($this->reorderDate($now)),
            default => 'Aman',
        };
    }

    /** Perkiraan tanggal ketika daya tahan menyentuh titik order ulang. */
    public function reorderDate(CarbonInterface $now): CarbonInterface
    {
        $monthsLeft = max(0.0, ($this->months() ?? 0.0) - $this->reorderMonths);

        return $now->copy()->addDays((int) round($monthsLeft * 30.4));
    }
}
