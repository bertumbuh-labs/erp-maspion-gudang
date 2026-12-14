<?php

use App\Enums\CastType;
use App\Enums\Role;
use App\Livewire\Master\Coatings;
use App\Livewire\Master\Materials;
use App\Models\Alloy;
use App\Models\Coating;
use App\Models\Material;
use App\Models\Temper;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $this->temper = Temper::factory()->create(['code' => 'H0']);
    $this->violet = Coating::factory()->create(['code' => 'VIOLET', 'name' => 'Violet']);
});

function makeCoatedCircle(object $test, ?Coating $coating = null, float $diameter = 315.0, array $extra = []): Material
{
    return Material::factory()->create([
        'alloy_id' => $test->alloy->id, 'temper_id' => $test->temper->id, 'coating_id' => $coating?->id,
        'thickness_mm' => 0.70, 'diameter_mm' => $diameter, ...$extra,
    ]);
}

it('memberi coating Plain pada bahan yang tidak menyebut coating, tanpa mengubah kode dan nama', function () {
    $material = makeCoatedCircle($this);

    expect($material->coating->is_plain)->toBeTrue()
        ->and($material->code)->toBe('1100-H0-0.70x315-CC')
        ->and($material->display_name)->toBe('0,70 × 315 · 1100 H0 · CC');
});

it('menambahkan akhiran coating di kode dan nama setelah jenis cor', function () {
    $material = makeCoatedCircle($this, $this->violet);

    expect($material->code)->toBe('1100-H0-0.70x315-CC-VIOLET')
        ->and($material->display_name)->toBe('0,70 × 315 · 1100 H0 · CC · Violet')
        ->and($material->code_without_cast_type)->toBe('1100-H0-0.70x315-VIOLET');
});

it('menambahkan akhiran coating juga pada bahan yang jenis cornya kosong', function () {
    $material = makeCoatedCircle($this, $this->violet, extra: ['cast_type' => null]);

    expect($material->code)->toBe('1100-H0-0.70x315-VIOLET')
        ->and($material->display_name)->toBe('0,70 × 315 · 1100 H0 · Violet')
        ->and($material->code_without_cast_type)->toBe('1100-H0-0.70x315-VIOLET');
});

it('menghitung berat coating dengan rumus yang sama seperti Plain', function () {
    $plain = makeCoatedCircle($this);
    $coated = makeCoatedCircle($this, $this->violet);

    expect($coated->weight_per_piece_kg)->toBe($plain->weight_per_piece_kg);
});

it('mengizinkan bahan Plain dan berwarna berukuran sama berdampingan, tetapi menolak kembar', function () {
    makeCoatedCircle($this);
    makeCoatedCircle($this, $this->violet);
    makeCoatedCircle($this, Coating::factory()->create(['code' => 'HIJAU', 'name' => 'Hijau']));

    expect(Material::count())->toBe(3);

    makeCoatedCircle($this, $this->violet);
})->throws(QueryException::class);

it('mencari bahan berdasarkan ukuran hanya pada yang Plain kecuali coating disebut', function () {
    $plain = makeCoatedCircle($this);
    $violet = makeCoatedCircle($this, $this->violet);
    $spec = ['form' => 'circle', 'alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id, 'thickness_mm' => 0.70, 'diameter_mm' => 315.0];

    expect(Material::findBySize($spec)->is($plain))->toBeTrue()
        ->and(Material::findBySize([...$spec, 'coating_id' => $this->violet->id])->is($violet))->toBeTrue()
        ->and(Material::findDuplicate([...$spec, 'cast_type' => CastType::CC, 'coating_id' => $this->violet->id])->is($violet))->toBeTrue();
});

it('menampilkan coating di view vw_materials', function () {
    makeCoatedCircle($this);
    makeCoatedCircle($this, $this->violet);

    expect(DB::table('vw_materials')->orderBy('id')->pluck('coating')->all())->toBe(['Plain', 'Violet']);
});

it('membuat Plain kembali bila hilang, misalnya setelah master direset', function () {
    Coating::query()->where('is_plain', true)->forceDelete();

    $material = makeCoatedCircle($this);

    expect($material->coating->code)->toBe('PLAIN')
        ->and(Coating::where('is_plain', true)->count())->toBe(1);
});

describe('halaman bahan', function () {
    beforeEach(fn () => actingAs(userWithRole(Role::User)));

    function fillCoatedCircle($component, object $test, ?int $coatingId)
    {
        return $component->call('create')
            ->set('form', 'circle')
            ->set('cast_type', 'CC')
            ->set('alloy_id', $test->alloy->id)
            ->set('temper_id', $test->temper->id)
            ->set('thickness_mm', '0.7')
            ->set('diameter_mm', '315')
            ->set('coating_id', $coatingId);
    }

    it('memakai Plain sebagai coating bawaan form bahan baru', function () {
        Livewire::test(Materials::class)
            ->call('create')
            ->assertSet('coating_id', Coating::plain()->id);
    });

    it('menyimpan bahan berwarna dan menampilkan pratinjau kodenya', function () {
        $component = fillCoatedCircle(Livewire::test(Materials::class), $this, $this->violet->id);

        expect($component->instance()->preview()['code'])->toBe('1100-H0-0.70x315-CC-VIOLET');

        $component->call('save')->assertHasNoErrors();

        expect(Material::first())
            ->coating_id->toBe($this->violet->id)
            ->code->toBe('1100-H0-0.70x315-CC-VIOLET');
    });

    it('menolak coating yang tidak ada', function () {
        fillCoatedCircle(Livewire::test(Materials::class), $this, 999999)
            ->call('save')
            ->assertHasErrors(['coating_id']);
    });

    it('menolak bahan berwarna yang kembar tetapi menerima warna lain dengan ukuran sama', function () {
        makeCoatedCircle($this, $this->violet);

        fillCoatedCircle(Livewire::test(Materials::class), $this, $this->violet->id)
            ->call('save')
            ->assertHasErrors(['duplicate']);

        fillCoatedCircle(Livewire::test(Materials::class), $this, Coating::plain()->id)
            ->call('save')
            ->assertHasNoErrors();

        expect(Material::count())->toBe(2);
    });

    it('memfilter bahan berdasarkan coating', function () {
        makeCoatedCircle($this);
        $violet = makeCoatedCircle($this, $this->violet, 195.0);

        Livewire::test(Materials::class)
            ->set('coatingFilter', (string) $this->violet->id)
            ->assertSee($violet->display_name)
            ->assertDontSee('0,70 × 315 · 1100 H0 · CC<', false);
    });
});

describe('halaman coating', function () {
    beforeEach(fn () => actingAs(userWithRole(Role::Administrator)));

    it('menambah coating baru dengan kode huruf besar', function () {
        Livewire::test(Coatings::class)
            ->call('create')
            ->set('form.code', 'pink')
            ->set('form.name', 'Pink')
            ->call('save')
            ->assertHasNoErrors();

        expect(Coating::where('code', 'PINK')->exists())->toBeTrue();
    });

    it('memperbarui kode dan nama bahan ketika coating diganti nama', function () {
        $material = makeCoatedCircle($this, $this->violet);

        Livewire::test(Coatings::class)
            ->call('edit', $this->violet->id)
            ->set('form.name', 'Ungu')
            ->call('save')
            ->assertHasNoErrors();

        expect($material->fresh()->display_name)->toBe('0,70 × 315 · 1100 H0 · CC · Ungu');
    });

    it('tidak menghapus atau menonaktifkan Plain', function () {
        $plain = Coating::plain();

        Livewire::test(Coatings::class)
            ->call('delete', $plain->id)
            ->call('toggleActive', $plain->id);

        expect($plain->fresh())->is_active->toBeTrue()->deleted_at->toBeNull();
    });

    it('tidak menghapus coating yang sudah dipakai bahan', function () {
        makeCoatedCircle($this, $this->violet);

        Livewire::test(Coatings::class)->call('delete', $this->violet->id);

        expect($this->violet->fresh())->not->toBeNull()->deleted_at->toBeNull();
    });

    it('menghapus coating yang belum dipakai', function () {
        Livewire::test(Coatings::class)->call('delete', $this->violet->id);

        expect(Coating::find($this->violet->id))->toBeNull();
    });
});
