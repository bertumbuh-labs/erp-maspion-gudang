<?php

use App\Support\StockEndurance;
use Carbon\CarbonImmutable;

function endurance(float $stock, float $onOrder, float $avg = 100.0, float $reorder = 4.0, bool $hasStock = true): StockEndurance
{
    return new StockEndurance('AA', 'Gudang AA', $stock, $onOrder, $avg, $reorder, hasStock: $hasStock);
}

it('menghitung daya tahan dari stok ditambah sisa order dibagi pemakaian rata-rata', function () {
    expect(endurance(300, 150)->months())->toBe(4.5);
});

it('memisahkan bulan stok dan bulan sisa order untuk batang', function () {
    $row = endurance(300, 150);

    expect($row->stockMonths())->toBe(3.0)->and($row->onOrderMonths())->toBe(1.5);
});

it('menilai aman, waspada, dan kritis terhadap titik order ulang', function (float $stock, string $level) {
    expect(endurance($stock, 0)->level())->toBe($level);
})->with([
    'jauh di atas' => [600, 'ok'],
    'tepat 1 bulan di atas' => [500, 'ok'],
    'kurang dari 1 bulan di atas' => [450, 'watch'],
    'tepat di titik' => [400, 'watch'],
    'di bawah titik' => [399, 'critical'],
    'minus' => [-120, 'critical'],
]);

it('menyebut stok belum diinput bila tidak diketahui', function () {
    $row = endurance(0, 0, 0, 3.0, hasStock: false);

    expect($row->months())->toBeNull()
        ->and($row->level())->toBe('unknown')
        ->and($row->statusText(CarbonImmutable::now()))->toBe('Stok belum diinput');
});

it('tidak membagi dengan nol bila pemakaian rata-rata nol', function () {
    expect(endurance(100, 0, 0.0)->months())->toBeNull();
});

it('menulis teks status', function () {
    $now = CarbonImmutable::parse('2026-12-02');

    expect(endurance(600, 0)->statusText($now))->toBe('Aman')
        ->and(endurance(300, 0)->statusText($now))->toBe('Order sekarang')
        ->and(endurance(450, 0)->statusText($now))->toBe('Mulai order ±Des 2026')
        ->and(endurance(400, 0)->reorderDate($now)->toDateString())->toBe('2026-12-02');
});

it('memperkirakan bulan mulai order dari sisa daya tahan di atas titik', function () {
    $now = CarbonImmutable::parse('2026-12-02');

    expect(endurance(490, 0)->reorderDate($now)->toDateString())->toBe('2026-12-29');
});
