<?php

use App\Enums\CastType;
use App\Enums\MaterialForm;
use App\Support\MaterialSpec;

it('membuat kode otomatis untuk setiap bentuk bahan', function (MaterialForm $form, array $size, string $expected) {
    $code = MaterialSpec::code($form, $size['alloy'], $size['temper'], $size['t'], $size['d'] ?? null, $size['w'] ?? null, $size['l'] ?? null);

    expect($code)->toBe($expected);
})->with([
    'circle' => [MaterialForm::Circle, ['alloy' => '1100', 'temper' => 'H0', 't' => 0.5, 'd' => 460.0], '1100-H0-0.50x460'],
    'circle desimal' => [MaterialForm::Circle, ['alloy' => '1100', 'temper' => 'H0', 't' => 0.7, 'd' => 195.5], '1100-H0-0.70x195.5'],
    'rectangle' => [MaterialForm::Rectangle, ['alloy' => '3003', 'temper' => 'H0', 't' => 2.0, 'w' => 500.0, 'l' => 750.0], '3003-H0-2.00x500x750'],
    'coil' => [MaterialForm::Coil, ['alloy' => '1100', 'temper' => 'H14', 't' => 0.5, 'w' => 110.0], '1100-H14-0.50xW110-COIL'],
    'sheet' => [MaterialForm::Sheet, ['alloy' => '1100', 'temper' => 'H0', 't' => 0.5], '1100-H0-0.50-SHEET'],
    'lainnya' => [MaterialForm::Other, ['alloy' => '1100', 'temper' => 'H0', 't' => 0.5], '1100-H0-0.50-OTHER'],
    'oval' => [MaterialForm::Oval, ['alloy' => '3003', 'temper' => 'H0', 't' => 1.4, 'w' => 425.0, 'l' => 425.0], '3003-H0-1.40x425x425-OVAL'],
]);

it('membuat nama tampilan dengan koma desimal', function () {
    expect(MaterialSpec::displayName(MaterialForm::Circle, '1100', 'H0', 0.5, 460.0))
        ->toBe('0,50 × 460 · 1100 H0')
        ->and(MaterialSpec::displayName(MaterialForm::Rectangle, '3003', 'H0', 2.0, null, 500.0, 750.0))
        ->toBe('2,00 × 500 × 750 · 3003 H0')
        ->and(MaterialSpec::displayName(MaterialForm::Coil, '1100', 'H14', 0.5, null, 110.0))
        ->toBe('0,50 × 110 coil · 1100 H14')
        ->and(MaterialSpec::displayName(MaterialForm::Oval, '3003', 'H0', 1.4, null, 425.0, 425.0))
        ->toBe('1,40 × 425 × 425 oval · 3003 H0');
});

it('menambahkan jenis cor di belakang kode untuk setiap bentuk bahan', function (MaterialForm $form, array $size, CastType $castType, string $expected) {
    $code = MaterialSpec::code($form, $size['alloy'], $size['temper'], $size['t'], $size['d'] ?? null, $size['w'] ?? null, $size['l'] ?? null, $castType);

    expect($code)->toBe($expected);
})->with([
    'circle CC' => [MaterialForm::Circle, ['alloy' => '1100', 'temper' => 'H0', 't' => 0.75, 'd' => 400.0], CastType::CC, '1100-H0-0.75x400-CC'],
    'circle DC' => [MaterialForm::Circle, ['alloy' => '1100', 'temper' => 'H0', 't' => 0.75, 'd' => 400.0], CastType::DC, '1100-H0-0.75x400-DC'],
    'rectangle DC' => [MaterialForm::Rectangle, ['alloy' => '3003', 'temper' => 'H0', 't' => 2.0, 'w' => 500.0, 'l' => 750.0], CastType::DC, '3003-H0-2.00x500x750-DC'],
    'coil CC' => [MaterialForm::Coil, ['alloy' => '1100', 'temper' => 'H14', 't' => 0.5, 'w' => 110.0], CastType::CC, '1100-H14-0.50xW110-COIL-CC'],
]);

it('menambahkan jenis cor di belakang nama tampilan dan tidak mengubah nama bila jenis cor kosong', function () {
    expect(MaterialSpec::displayName(MaterialForm::Circle, '1100', 'H0', 0.75, 400.0, castType: CastType::CC))->toBe('0,75 × 400 · 1100 H0 · CC')
        ->and(MaterialSpec::displayName(MaterialForm::Circle, '1100', 'H0', 0.75, 400.0, castType: CastType::DC))->toBe('0,75 × 400 · 1100 H0 · DC')
        ->and(MaterialSpec::displayName(MaterialForm::Circle, '1100', 'H0', 0.75, 400.0))->toBe('0,75 × 400 · 1100 H0');
});

it('menghitung berat circle 0,70 × 195 alloy 1100 mendekati 0,0564 kg', function () {
    expect(MaterialSpec::weightPerPiece(MaterialForm::Circle, 2.70, 0.70, 195.0))->toBe(0.0564)
        ->and(MaterialSpec::weightPerPiece(MaterialForm::Circle, 2.70, 0.50, 460.0))->toBe(0.2244);
});

it('menghitung berat rectangle dan tidak menghitung coil atau sheet', function () {
    expect(MaterialSpec::weightPerPiece(MaterialForm::Rectangle, 2.73, 2.0, null, 500.0, 750.0))->toBe(2.0475)
        ->and(MaterialSpec::weightPerPiece(MaterialForm::Coil, 2.70, 0.5, null, 110.0))->toBeNull()
        ->and(MaterialSpec::weightPerPiece(MaterialForm::Sheet, 2.70, 0.5))->toBeNull();
});

it('menghitung berat oval dengan luas elips seperti catatan gudang', function () {
    expect(MaterialSpec::weightPerPiece(MaterialForm::Oval, 2.70, 1.4, null, 425.0, 425.0))->toBe(0.5362);
});

it('menulis ukuran untuk dokumen keluar sesuai bentuk bahan', function () {
    expect(MaterialSpec::size(MaterialForm::Circle, 0.4, 315.0))->toBe('0,40 x 315')
        ->and(MaterialSpec::size(MaterialForm::Circle, 0.45, 385.5, decimal: '.'))->toBe('0.45 x 385.5')
        ->and(MaterialSpec::size(MaterialForm::Rectangle, 0.5, null, 500.0, 750.0))->toBe('0,50 x 500 x 750')
        ->and(MaterialSpec::size(MaterialForm::Coil, 0.5, null, 1250.0))->toBe('0,50 x 1250')
        ->and(MaterialSpec::size(MaterialForm::Sheet, 0.5))->toBe('0,50');
});
