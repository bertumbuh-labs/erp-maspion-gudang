<?php

use App\Enums\MaterialForm;
use App\Enums\MovementClass;
use App\Enums\ProductComponentType;
use App\Enums\ProductNameStatus;
use App\Models\Division;
use App\Models\Machine;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductCategory;
use App\Models\ProductComponent;
use App\Models\Supplier;
use App\Models\Temper;
use Database\Seeders\RealMasterDataSeeder;
use Illuminate\Support\Facades\DB;

/**
 * @return list<array<string, string>>
 */
function seedCsv(string $file): array
{
    $handle = fopen(database_path('seeders/data/'.$file), 'r');
    $header = fgetcsv($handle, escape: '');
    $rows = [];

    while (($line = fgetcsv($handle, escape: '')) !== false) {
        $rows[] = array_combine($header, $line);
    }

    fclose($handle);

    return $rows;
}

it('mengimpor data real gudang dan aman dijalankan ulang', function () {
    $this->seed(RealMasterDataSeeder::class);

    $counts = fn () => [
        Material::count(), MaterialStockParam::count(), Product::count(), ProductComponent::count(),
        ProductAlias::count(), DB::table('md_product_divisions')->count(), ProductCategory::count(), Machine::count(), Supplier::count(), Division::count(), Temper::count(),
    ];
    $first = $counts();

    $this->seed(RealMasterDataSeeder::class);

    expect($counts())->toBe($first)
        ->and($first)->toBe([822, 457, 559, 991, 1001, 631, 13, 6, 8, 6, 10]);
});

it('mengisi bahan, parameter stok, produk, dan BOM dari data real sesuai keputusan impor', function () {
    $this->seed(RealMasterDataSeeder::class);

    // Menggabungkan bahan tanpa temper dengan H0 yang sama dan membawa kode lama serta kelas yang paling aktif.
    (function () {
        $material = Material::where('code', '1100-H0-1.50x305')->firstOrFail();
        $param = $material->stockParams()->whereHas('warehouse', fn ($q) => $q->where('code', 'AA'))->firstOrFail();

        expect($material->notes)->toContain('Digabung dengan baris sumber CIRCLE|1100|?|1.50x305')
            ->and($param->movement_class)->toBe(MovementClass::Fast)
            ->and((float) $param->buffer_kg)->toBe(1770.0)
            ->and($param->preferredSupplier->code)->toBe('YOTO');
    })();

    // Menahan bahan yang perlu dicek gudang sebagai nonaktif dengan catatan.
    (function () {
        $inactive = Material::where('is_active', false)->pluck('code')->sort()->values()->all();

        expect($inactive)->toHaveCount(9)
            ->and($inactive)->toContain('3003-H0-1.40x425x425-OVAL', '1100-H12-0.70x226-DC', '1100-FAB-4.00x1000x2000')
            ->and(Temper::where('is_active', false)->pluck('code')->sort()->values()->all())->toBe(['1_5H', 'FAB', 'WARNA'])
            ->and(Material::where('is_active', false)->whereNull('notes')->count())->toBe(0);
    })();

    // Memakai berat timbangan bila ada dan rumus density 2,70 selain itu, sama dengan catatan seed.
    (function () {
        $checked = 0;

        foreach (seedCsv('01_bahan_baku.csv') as $row) {
            $material = Material::query()
                ->where('form', $row['form'] === 'sheet' ? MaterialForm::Rectangle->value : $row['form'])
                ->whereHas('alloy', fn ($q) => $q->where('code', $row['alloy']))
                ->whereHas('temper', fn ($q) => $q->where('code', $row['temper'] === '' ? 'H0' : $row['temper']))
                ->where('thickness_mm', $row['thickness_mm'])
                ->when($row['diameter_mm'] !== '', fn ($q) => $q->where('diameter_mm', $row['diameter_mm']), fn ($q) => $q->whereNull('diameter_mm'))
                ->when($row['width_mm'] !== '', fn ($q) => $q->where('width_mm', $row['width_mm']), fn ($q) => $q->whereNull('width_mm'))
                ->when($row['length_mm'] !== '', fn ($q) => $q->where('length_mm', $row['length_mm']), fn ($q) => $q->whereNull('length_mm'))
                ->first();

            if ($material === null || $row['weight_calc_kg'] === '' || str_contains($row['perlu_cek'], 'berat manual beda')) {
                continue;
            }

            $expected = $row['weight_manual_kg'] !== '' ? (float) $row['weight_manual_kg'] : (float) $row['weight_calc_kg'];

            expect((float) $material->weight_per_piece_kg)->toEqualWithDelta($expected, 0.00011, $row['key']);
            $checked++;
        }

        expect($checked)->toBeGreaterThan(780);
    })();

    // Memetakan jenis cor ke bahan: yang tercatat memakai akhiran kode, yang tidak tercatat tetap kosong tanpa akhiran.
    (function () {
        expect(Material::whereNull('cast_type')->count())->toBeGreaterThan(200)
            ->and(Material::whereNotNull('cast_type')->count())->toBeGreaterThan(400)
            ->and(Material::whereNotNull('cast_type')->get()->every(fn (Material $material) => str_ends_with($material->code, '-'.$material->cast_type->value)))->toBeTrue()
            ->and(Material::whereNull('cast_type')->get()->contains(fn (Material $material) => str_ends_with($material->code, '-CC') || str_ends_with($material->code, '-DC')))->toBeFalse()
            ->and(Material::where('legacy_codes', 'BBC050-0460DL')->exists() || Material::where('legacy_codes', 'like', '%BBC050-0460DL%')->exists())->toBeTrue();
    })();

    // Mengimpor produk dengan satu nama baku untuk semua divisi, BOM per divisi, dan alias.
    (function () {
        $dandang = Product::where('code', 'DANDANG-EKONOMI-36')->firstOrFail();
        $sarangan = fn (string $division) => $dandang->components()
            ->where('component', ProductComponentType::Strainer)
            ->whereHas('division', fn ($q) => $q->where('code', $division))
            ->firstOrFail();

        expect($dandang->name)->toBe('DANDANG EKONOMI 36')
            ->and($dandang->name_status)->toBe(ProductNameStatus::Baku)
            ->and($dandang->divisions()->orderBy('code')->pluck('code')->all())->toBe(['AA-LOCAL', 'AIII'])
            ->and($sarangan('AA-LOCAL')->material->temper->code)->toBe('H0')
            ->and($sarangan('AIII')->material->temper->code)->toBe('H12')
            ->and($dandang->aliases()->where('alias_type', 'nama_hutang_produksi')->pluck('sales_code')->filter()->all())
            ->toContain('DEKO36', 'DEKOB36', 'ZPEGDEKO36');

        expect(Product::where('name_status', ProductNameStatus::PerluCek)->count())->toBe(260)
            ->and(Product::where('name_status', ProductNameStatus::Baku)->count())->toBe(191)
            ->and(Division::where('code', 'A3-MIKADO')->firstOrFail()->products()->count())->toBe(55)
            ->and(Division::where('code', 'A3-MIKADO')->first()->warehouse->code)->toBe('A3-MKD')
            ->and(ProductComponent::where('component', ProductComponentType::Lid)->exists())->toBeTrue()
            ->and(ProductComponent::where('component', ProductComponentType::Middle)->exists())->toBeTrue()
            ->and(ProductComponent::where('pieces_per_unit', '!=', 1)->count())->toBe(0)
            ->and(ProductAlias::where('alias_norm', 'PC EKO 36')->value('product_id'))->toBe($dandang->id);
    })();

    // Menggabungkan alias kembar di divisi yang sama dengan semua kode barang jadinya.
    (function () {
        $alias = ProductAlias::where('alias_norm', 'WAJAN 26 CM')->whereHas('division', fn ($q) => $q->where('code', 'AIII'))->firstOrFail();

        expect($alias->sales_code)->toBe('WJA26, ZXWJA26');
    })();

    // Mengimpor parameter stok per gudang dengan supplier utama.
    (function () {
        expect(MaterialStockParam::whereHas('warehouse', fn ($q) => $q->where('code', 'AA'))->count())->toBeGreaterThan(250)
            ->and(MaterialStockParam::where('movement_class', MovementClass::Fast)->whereNull('preferred_supplier_id')->count())->toBe(0)
            ->and(Supplier::where('code', 'INTIBUMI')->first()->currency)->toBe('IDR');
    })();
});
