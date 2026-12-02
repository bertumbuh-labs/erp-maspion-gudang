<?php

use App\Models\Alloy;
use App\Models\Division;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\Warehouse;
use Database\Seeders\AlloySeeder;
use Database\Seeders\DivisionSeeder;
use Database\Seeders\MachineSeeder;
use Database\Seeders\ProductCategorySeeder;
use Database\Seeders\SupplierSeeder;
use Database\Seeders\TemperSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Support\Facades\DB;

function seedMaster(): void
{
    test()->seed([
        WarehouseSeeder::class, AlloySeeder::class, TemperSeeder::class, DivisionSeeder::class,
        SupplierSeeder::class, MachineSeeder::class, ProductCategorySeeder::class,
    ]);
}

it('mengisi master awal sesuai spesifikasi dan aman dijalankan ulang', function () {
    seedMaster();
    seedMaster();

    expect(Alloy::pluck('density', 'code')->map(fn ($d) => (float) $d)->all())->toBe(['1100' => 2.7, '3003' => 2.7, '5052' => 2.7, '6061' => 2.7])
        ->and(Temper::pluck('code')->sort()->values()->all())->toBe(['H0', 'H11', 'H12', 'H14', 'H18', 'H22', 'T6'])
        ->and(Division::count())->toBe(6)
        ->and(Division::where('code', 'A3-MIKADO')->first()->warehouse->code)->toBe('A3-MKD')
        ->and(Division::where('code', 'AA-LOCAL')->first()->warehouse->code)->toBe('AA')
        ->and(Supplier::count())->toBe(8)
        ->and(Supplier::where('code', 'NINGBO-JINYI')->first()->parent->code)->toBe('SHENMA')
        ->and(Supplier::where('code', 'YOTO')->first()->contract_prefix)->toBe('SLPT')
        ->and(Warehouse::where('code', 'LIS2')->exists())->toBeFalse();
});

it('mengenali penulisan temper lama di file gudang', function (string $written, ?string $expected) {
    seedMaster();

    expect(Temper::resolve($written)?->code)->toBe($expected);
})->with([
    ['H-O', 'H0'], ['SF', 'H0'], ['h14', 'H14'], ['H14/IMP', 'H14'], ['½ H', 'H14'], ['¼', 'H12'], ['XYZ', null],
]);

it('menyediakan view bahan, BOM, dan peta pemakaian', function () {
    $alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $temper = Temper::factory()->create(['code' => 'H0']);
    $material = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $temper->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);
    $product = Product::factory()->create(['code' => 'PC-1']);
    ProductComponent::factory()->create(['product_id' => $product->id, 'material_id' => $material->id, 'pieces_per_unit' => 2]);

    expect(DB::table('vw_materials')->where('code', $material->code)->value('alloy'))->toBe('1100');

    $bom = DB::table('vw_products_bom')->where('product_code', 'PC-1')->first();
    expect((float) $bom->kg_per_unit)->toBe(0.4488)->and($bom->component)->toBe('body');

    expect(DB::table('vw_material_usage_map')->where('material_id', $material->id)->value('product_code'))->toBe('PC-1');

    $material->delete();
    expect(DB::table('vw_materials')->where('id', $material->id)->exists())->toBeFalse()
        ->and(DB::table('vw_products_bom')->where('product_code', 'PC-1')->exists())->toBeFalse();
});
