<?php

use App\Support\Fmt;
use Carbon\CarbonImmutable;

it('memformat berat dalam ton dengan 1 desimal dan pemisah id-ID', function () {
    expect(Fmt::tons(282.9))->toBe('282,9 t')
        ->and(Fmt::tons(1430.5))->toBe('1.430,5 t');
});

it('memformat berat dalam kg tanpa desimal', function () {
    expect(Fmt::kg(1245))->toBe('1.245 kg');
});

it('memformat daya tahan dalam bulan', function () {
    expect(Fmt::months(4.5))->toBe('4,5 bln')->and(Fmt::months(null))->toBe('— bln');
});

it('memakai tanda minus asli untuk angka negatif', function () {
    expect(Fmt::tons(-1.2))->toBe('−1,2 t');
});

it('memformat tanggal dan jam dengan bulan singkat Indonesia', function () {
    $date = CarbonImmutable::parse('2026-12-02 14:05:00');

    expect(Fmt::date($date))->toBe('2 Des 2026')
        ->and(Fmt::dateTime($date))->toBe('2 Des 2026, 14.05')
        ->and(Fmt::monthYear($date))->toBe('Des 2026');
});
