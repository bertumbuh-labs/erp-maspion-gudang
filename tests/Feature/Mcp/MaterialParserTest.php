<?php

use App\Models\Alloy;
use App\Models\Material;
use App\Models\Temper;
use App\Support\MaterialParser;

beforeEach(function () {
    $alloy1100 = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $alloy3003 = Alloy::factory()->create(['code' => '3003', 'density' => 2.73]);
    $soft = Temper::factory()->create(['code' => 'H0']);
    $halfHard = Temper::factory()->create(['code' => 'H14']);

    $this->soft460 = Material::factory()->create([
        'alloy_id' => $alloy1100->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5,
        'diameter_mm' => 460, 'legacy_codes' => 'BBC050-0460DL, BBC050-0460LZ',
    ]);
    $this->halfHard460 = Material::factory()->create([
        'alloy_id' => $alloy1100->id, 'temper_id' => $halfHard->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460,
    ]);
    $this->alloy3003 = Material::factory()->create([
        'alloy_id' => $alloy3003->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.8, 'diameter_mm' => 520,
    ]);
    $this->sheet = Material::factory()->rectangle()->create([
        'alloy_id' => $alloy1100->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5, 'width_mm' => 1120, 'length_mm' => 1160,
    ]);
    $this->coil = Material::factory()->coil()->create([
        'alloy_id' => $alloy1100->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5, 'width_mm' => 460,
    ]);
});

it('menemukan bahan yang sama dari berbagai penulisan', function (string $text) {
    $found = MaterialParser::match($text);

    expect($found)->toHaveCount(1)
        ->and($found->first()->id)->toBe($this->soft460->id);
})->with([
    'ukuran koma dan temper' => '0,5x460 H0',
    'ukuran titik, X besar, soft' => '0.50 X 460 soft 1100',
    'kode ERP' => '1100-H0-0.50x460',
    'kode ERP huruf kecil' => '1100-h0-0.50x460',
    'kode gudang lama' => 'BBC050-0460DL',
    'kode gudang lama kedua' => 'bbc050-0460lz',
    'nama tampilan' => '0,50 × 460 · 1100 H0',
    'kode dengan awalan jenis cor' => 'CC-1100-H0-0.50x460 circle',
]);

it('menemukan bahan CC dan DC lewat kode, dan kode tanpa akhiran mengembalikan keduanya', function () {
    $soft460Dc = Material::factory()->create([
        'alloy_id' => $this->soft460->alloy_id, 'temper_id' => $this->soft460->temper_id, 'thickness_mm' => 0.5,
        'diameter_mm' => 460, 'cast_type' => 'DC',
    ]);

    expect($this->soft460->code)->toBe('1100-H0-0.50x460-CC')
        ->and($soft460Dc->code)->toBe('1100-H0-0.50x460-DC')
        ->and(MaterialParser::match('1100-H0-0.50x460-CC')->pluck('id')->all())->toBe([$this->soft460->id])
        ->and(MaterialParser::match('1100-h0-0.50x460-dc')->pluck('id')->all())->toBe([$soft460Dc->id])
        ->and(MaterialParser::match('1100-H0-0.50x460')->pluck('id')->all())->toEqualCanonicalizing([$this->soft460->id, $soft460Dc->id]);
});

it('mengembalikan semua pilihan bila tulisan ambigu, tidak menebak', function () {
    $found = MaterialParser::match('0,5 x 460 circle');

    expect($found->pluck('id')->all())->toEqualCanonicalizing([$this->soft460->id, $this->halfHard460->id]);
});

it('membedakan temper dari nama lama dan setengah keras', function () {
    expect(MaterialParser::match('0,5 x 460 1/2 hard')->pluck('id')->all())->toBe([$this->halfHard460->id])
        ->and(MaterialParser::match('0,5x460 h14')->pluck('id')->all())->toBe([$this->halfHard460->id]);
});

it('membaca nama alloy lama 3S dan 5S', function () {
    expect(MaterialParser::match('3S 0,8x520')->pluck('id')->all())->toBe([$this->alloy3003->id]);
});

it('memilih circle bila tidak disebut bentuknya, dan coil hanya bila diminta atau tidak ada circle-nya', function () {
    expect(MaterialParser::match('0,5 x 460 coil')->pluck('id')->all())->toBe([$this->coil->id])
        ->and(MaterialParser::match('0,5 x 460 soft')->pluck('id')->all())->toBe([$this->soft460->id]);

    $this->soft460->update(['is_active' => false]);

    expect(MaterialParser::match('0,5 x 460 soft')->pluck('id')->all())->toBe([$this->coil->id]);
});

it('menemukan lembar persegi dari tiga ukuran', function () {
    expect(MaterialParser::match('0,50 x 1120 x 1160')->pluck('id')->all())->toBe([$this->sheet->id]);
});

it('mengembalikan kosong bila tidak ada yang cocok atau tulisan tidak bisa dibaca', function (string $text) {
    expect(MaterialParser::match($text))->toBeEmpty();
})->with([
    'ukuran tidak ada' => '9,99 x 999',
    'bukan ukuran' => 'aluminium bagus',
    'kosong' => '   ',
    'terlalu panjang' => str_repeat('0,5x460 ', 20),
]);

it('tidak mengembalikan bahan nonaktif', function () {
    $this->soft460->update(['is_active' => false]);

    expect(MaterialParser::match('BBC050-0460DL'))->toBeEmpty()
        ->and(MaterialParser::match('0,5x460 H0 circle'))->toBeEmpty();
});
