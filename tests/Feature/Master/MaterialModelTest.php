<?php

use App\Enums\CastType;
use App\Enums\MaterialForm;
use App\Models\Alloy;
use App\Models\Material;
use App\Models\ProductComponent;
use App\Models\Temper;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $this->temper = Temper::factory()->create(['code' => 'H0']);
});

function makeCircle(Alloy $alloy, Temper $temper, float $thickness = 0.70, float $diameter = 195.0, array $extra = []): Material
{
    return Material::factory()->create([
        'alloy_id' => $alloy->id, 'temper_id' => $temper->id,
        'thickness_mm' => $thickness, 'diameter_mm' => $diameter, ...$extra,
    ]);
}

it('mengisi kode, nama tampilan, dan berat saat bahan dibuat', function () {
    $material = makeCircle($this->alloy, $this->temper);

    expect($material->code)->toBe('1100-H0-0.70x195-CC')
        ->and($material->display_name)->toBe('0,70 × 195 · 1100 H0 · CC')
        ->and((float) $material->weight_per_piece_kg)->toBe(0.0564)
        ->and($material->weight_override)->toBeFalse();
});

it('menyediakan kode tanpa akhiran jenis cor untuk kotak pilih bahan', function () {
    $dc = makeCircle($this->alloy, $this->temper, extra: ['cast_type' => CastType::DC]);
    $untyped = makeCircle($this->alloy, $this->temper, 0.80, extra: ['cast_type' => null]);

    expect($dc->code)->toBe('1100-H0-0.70x195-DC')
        ->and($dc->code_without_cast_type)->toBe('1100-H0-0.70x195')
        ->and($untyped->code_without_cast_type)->toBe('1100-H0-0.80x195');
});

it('tidak menghitung berat coil', function () {
    $coil = Material::factory()->coil()->create([
        'alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id, 'thickness_mm' => 0.5,
    ]);

    expect($coil->code)->toBe('1100-H0-0.50xW110-COIL-CC')
        ->and($coil->weight_per_piece_kg)->toBeNull();
});

it('menolak spesifikasi yang sama persis', function () {
    makeCircle($this->alloy, $this->temper);

    makeCircle($this->alloy, $this->temper);
})->throws(QueryException::class);

it('menolak coil kembar walaupun kolom diameter dan panjang kosong', function () {
    $attributes = ['alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id, 'thickness_mm' => 0.5];
    Material::factory()->coil()->create($attributes);

    Material::factory()->coil()->create($attributes);
})->throws(QueryException::class);

it('mengizinkan spesifikasi sama setelah bahan lama dihapus', function () {
    $first = makeCircle($this->alloy, $this->temper);
    $first->delete();

    expect(makeCircle($this->alloy, $this->temper)->exists)->toBeTrue();
});

it('menemukan duplikat untuk ditampilkan di form', function () {
    $existing = makeCircle($this->alloy, $this->temper);

    $duplicate = Material::findDuplicate([
        'form' => MaterialForm::Circle, 'cast_type' => CastType::CC, 'alloy_id' => $this->alloy->id,
        'temper_id' => $this->temper->id, 'thickness_mm' => 0.70, 'diameter_mm' => 195, 'width_mm' => null, 'length_mm' => null,
    ]);

    expect($duplicate?->is($existing))->toBeTrue();
});

it('tidak mengubah berat saat density diubah, tetapi bisa dihitung ulang sengaja', function () {
    $auto = makeCircle($this->alloy, $this->temper);
    $manual = makeCircle($this->alloy, $this->temper, 0.5, 460.0, ['weight_override' => true, 'weight_per_piece_kg' => 0.25]);

    $this->alloy->update(['density' => 2.71]);
    expect((float) $auto->fresh()->weight_per_piece_kg)->toBe(0.0564);

    $updated = Material::recalculateWeights($this->alloy->fresh());

    expect($updated)->toBe(1)
        ->and((float) $auto->fresh()->weight_per_piece_kg)->toBe(0.0567)
        ->and((float) $manual->fresh()->weight_per_piece_kg)->toBe(0.25);
});

it('menghitung ulang berat bila ukuran berubah dan tidak ditimpa manual', function () {
    $material = makeCircle($this->alloy, $this->temper);

    $material->update(['diameter_mm' => 460]);

    expect((float) $material->fresh()->weight_per_piece_kg)->toBe(0.3141)
        ->and($material->fresh()->code)->toBe('1100-H0-0.70x460-CC');
});

it('mengizinkan bahan CC dan DC dengan ukuran sama berdampingan dengan kode berbeda', function () {
    $cc = makeCircle($this->alloy, $this->temper, 0.75, 400.0, ['cast_type' => CastType::CC]);
    $dc = makeCircle($this->alloy, $this->temper, 0.75, 400.0, ['cast_type' => CastType::DC]);

    expect($cc->code)->toBe('1100-H0-0.75x400-CC')
        ->and($dc->code)->toBe('1100-H0-0.75x400-DC')
        ->and($dc->display_name)->toBe('0,75 × 400 · 1100 H0 · DC')
        ->and($cc->id)->not->toBe($dc->id);
});

it('mengizinkan bahan hanya CC atau hanya DC tanpa pasangannya', function () {
    $dcOnly = makeCircle($this->alloy, $this->temper, 0.60, 310.0, ['cast_type' => CastType::DC]);

    expect($dcOnly->exists)->toBeTrue()
        ->and(Material::where('thickness_mm', 0.60)->where('diameter_mm', 310)->count())->toBe(1);
});

it('menolak dua bahan CC dengan ukuran sama', function () {
    makeCircle($this->alloy, $this->temper, 0.75, 400.0, ['cast_type' => CastType::CC]);

    makeCircle($this->alloy, $this->temper, 0.75, 400.0, ['cast_type' => CastType::CC]);
})->throws(QueryException::class);

it('memakai kode dan nama tanpa akhiran untuk bahan yang jenis cornya masih kosong', function () {
    $untyped = makeCircle($this->alloy, $this->temper, 0.75, 400.0, ['cast_type' => null]);

    expect($untyped->code)->toBe('1100-H0-0.75x400')
        ->and($untyped->display_name)->toBe('0,75 × 400 · 1100 H0');
});

it('menunjuk bahan yang jenis cornya kosong sebagai kembar saat bahan bertipe dibuat', function () {
    $untyped = makeCircle($this->alloy, $this->temper, 0.75, 400.0, ['cast_type' => null]);

    $spec = [
        'form' => MaterialForm::Circle, 'cast_type' => CastType::DC, 'alloy_id' => $this->alloy->id,
        'temper_id' => $this->temper->id, 'thickness_mm' => 0.75, 'diameter_mm' => 400, 'width_mm' => null, 'length_mm' => null,
    ];

    expect(Material::findDuplicate($spec))->toBeNull()
        ->and(Material::findUntypedTwin($spec)?->is($untyped))->toBeTrue()
        ->and(Material::findUntypedTwin([...$spec, 'cast_type' => null]))->toBeNull();
});

it('mencari bahan lewat ukuran tanpa memandang jenis cor', function () {
    $dc = makeCircle($this->alloy, $this->temper, 0.75, 400.0, ['cast_type' => CastType::DC]);

    $found = Material::findBySize([
        'form' => MaterialForm::Circle, 'alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id,
        'thickness_mm' => 0.75, 'diameter_mm' => 400, 'width_mm' => null, 'length_mm' => null,
    ]);

    expect($found?->is($dc))->toBeTrue();
});

it('menganggap bahan sudah dipakai bila ada di BOM', function () {
    $material = makeCircle($this->alloy, $this->temper);
    expect($material->isInUse())->toBeFalse();

    ProductComponent::factory()->create(['material_id' => $material->id]);

    expect($material->fresh()->isInUse())->toBeTrue();
});

it('menghitung kebutuhan kg per unit dari BOM', function () {
    $material = makeCircle($this->alloy, $this->temper, 0.5, 460.0);
    $component = ProductComponent::factory()->create(['material_id' => $material->id, 'pieces_per_unit' => 2]);

    expect($component->load('material')->kgPerUnit())->toBe(0.4488);
});
