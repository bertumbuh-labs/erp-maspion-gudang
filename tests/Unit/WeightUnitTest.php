<?php

use App\Enums\WeightUnit;

it('mengubah angka antara kg dan ton', function () {
    expect(WeightUnit::Ton->fromKg(24500.0))->toBe(24.5)
        ->and(WeightUnit::Ton->toKg(24.5))->toBe(24500.0)
        ->and(WeightUnit::Ton->toKg(1.2345678))->toBe(1234.568)
        ->and(WeightUnit::Kg->fromKg(24500.0))->toBe(24500.0)
        ->and(WeightUnit::Kg->toKg(24500.0))->toBe(24500.0);
});

it('menampilkan ton dengan 3 desimal lebih banyak supaya ketelitian kg tidak hilang', function () {
    expect(WeightUnit::Kg->formatWithSymbol(1245.0))->toBe('1.245 kg')
        ->and(WeightUnit::Ton->formatWithSymbol(1245.0))->toBe('1,245 t')
        ->and(WeightUnit::Ton->format(24131.5, 3))->toBe('24,131500')
        ->and(WeightUnit::Ton->format(-500.0))->toBe('−0,500');
});

it('mengganti label kg menjadi ton hanya saat ton dipilih', function () {
    expect(WeightUnit::Kg->relabel('Stok good (kg)'))->toBe('Stok good (kg)')
        ->and(WeightUnit::Ton->relabel('Stok good (kg)'))->toBe('Stok good (ton)')
        ->and(WeightUnit::Ton->relabel('Lembar'))->toBe('Lembar');
});

it('mengubah nilai database menjadi isian polos dan sebaliknya tanpa kehilangan berat', function () {
    expect(WeightUnit::Kg->inputFromKg('1245.500'))->toBe('1245.5')
        ->and(WeightUnit::Ton->inputFromKg('1245.500'))->toBe('1.2455')
        ->and(WeightUnit::Ton->inputFromKg('0.200'))->toBe('0.0002')
        ->and(WeightUnit::Ton->inputFromKg('0.000'))->toBe('0')
        ->and(WeightUnit::Ton->inputToKg('1.2455'))->toBe('1245.5')
        ->and(WeightUnit::Ton->inputToKg('30'))->toBe('30000')
        ->and(WeightUnit::Kg->inputToKg('400'))->toBe('400')
        ->and(WeightUnit::Ton->inputToKg(''))->toBe('')
        ->and(WeightUnit::Ton->inputFromKg(''))->toBe('');
});

it('memindahkan isian dari satu satuan ke satuan lain', function () {
    expect(WeightUnit::Kg->convertInputTo(WeightUnit::Ton, '400'))->toBe('0.4')
        ->and(WeightUnit::Ton->convertInputTo(WeightUnit::Kg, '0.4'))->toBe('400')
        ->and(WeightUnit::Kg->convertInputTo(WeightUnit::Kg, '400'))->toBe('400')
        ->and(WeightUnit::Kg->convertInputTo(WeightUnit::Ton, ''))->toBe('');
});

it('menghitung lembar dan kg dari berat per lembar', function () {
    expect(WeightUnit::piecesFromKg(1000.0, 10.8))->toBe(93)
        ->and(WeightUnit::piecesFromKg(1000.0, null))->toBeNull()
        ->and(WeightUnit::piecesFromKg(1000.0, 0.0))->toBeNull()
        ->and(WeightUnit::piecesFromKg(0.0, 10.8))->toBe(0)
        ->and(WeightUnit::piecesFromKg(1.0, 10.8))->toBe(1)
        ->and(WeightUnit::kgFromPieces(93, 10.8))->toBe(1004.4);
});

it('memperlakukan lembar seperti kg untuk angka yang bukan per baris bahan', function () {
    expect(WeightUnit::Pieces->label())->toBe('lembar')
        ->and(WeightUnit::Pieces->value)->toBe('pcs')
        ->and(WeightUnit::Pieces->symbol())->toBe('kg')
        ->and(WeightUnit::Pieces->formatWithSymbol(1245.0))->toBe('1.245 kg')
        ->and(WeightUnit::Pieces->relabel('Total (kg)'))->toBe('Total (kg)')
        ->and(WeightUnit::Pieces->relabelForRows('Berat (kg)'))->toBe('Berat (lembar)')
        ->and(WeightUnit::Ton->relabelForRows('Berat (kg)'))->toBe('Berat (ton)')
        ->and(WeightUnit::Pieces->inputToKg('400'))->toBe('400');
});
