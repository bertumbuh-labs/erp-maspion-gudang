<?php

use App\Enums\Role;
use App\Livewire\Master\MaterialDetail;
use App\Livewire\Master\Materials;
use App\Livewire\Master\ProductDetail;
use App\Livewire\Master\Products;
use App\Models\Alloy;
use App\Models\Division;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductCategory;
use App\Models\ProductComponent;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\Warehouse;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $this->temper = Temper::factory()->create(['code' => 'H0']);
    actingAs(userWithRole(Role::User));
});

function fillCircle($component, Alloy $alloy, Temper $temper, string $thickness = '0.7', string $diameter = '195')
{
    return $component->call('create')
        ->set('form', 'circle')
        ->set('cast_type', 'CC')
        ->set('alloy_id', $alloy->id)
        ->set('temper_id', $temper->id)
        ->set('thickness_mm', $thickness)
        ->set('diameter_mm', $diameter);
}

it('menampilkan pratinjau kode dan berat sebelum disimpan', function () {
    fillCircle(Livewire::test(Materials::class), $this->alloy, $this->temper)
        ->assertSee('0,70 × 195 · 1100 H0 · CC')
        ->assertSee('1100-H0-0.70x195-CC')
        ->assertSee('0,0564 kg');
});

it('menyimpan bahan circle dengan kode dan berat otomatis', function () {
    fillCircle(Livewire::test(Materials::class), $this->alloy, $this->temper)
        ->call('save')
        ->assertHasNoErrors();

    $material = Material::first();
    expect($material->code)->toBe('1100-H0-0.70x195-CC')
        ->and((float) $material->weight_per_piece_kg)->toBe(0.0564);
});

it('menyimpan coil dengan lebar strip tanpa berat per lembar', function () {
    Livewire::test(Materials::class)
        ->call('create')
        ->set('form', 'coil')
        ->set('cast_type', 'CC')
        ->set('alloy_id', $this->alloy->id)
        ->set('temper_id', $this->temper->id)
        ->set('thickness_mm', '0.5')
        ->set('width_mm', '110')
        ->call('save')
        ->assertHasNoErrors();

    $coil = Material::first();
    expect($coil->code)->toBe('1100-H0-0.50xW110-COIL-CC')->and($coil->weight_per_piece_kg)->toBeNull();
});

it('mewajibkan jenis cor untuk bahan baru', function () {
    Livewire::test(Materials::class)
        ->call('create')
        ->set('form', 'circle')
        ->set('alloy_id', $this->alloy->id)
        ->set('temper_id', $this->temper->id)
        ->set('thickness_mm', '0.75')
        ->set('diameter_mm', '400')
        ->call('save')
        ->assertHasErrors(['cast_type' => 'required']);

    expect(Material::count())->toBe(0);
});

it('menyimpan bahan DC walaupun bahan CC dengan ukuran sama sudah ada', function () {
    fillCircle(Livewire::test(Materials::class), $this->alloy, $this->temper, '0.75', '400')->call('save')->assertHasNoErrors();

    fillCircle(Livewire::test(Materials::class), $this->alloy, $this->temper, '0.75', '400')
        ->set('cast_type', 'DC')
        ->call('save')
        ->assertHasNoErrors();

    expect(Material::orderBy('id')->pluck('code')->all())->toBe(['1100-H0-0.75x400-CC', '1100-H0-0.75x400-DC']);
});

it('menolak bahan baru bila bahan yang sama tanpa jenis cor sudah ada', function () {
    $untyped = Material::factory()->create([
        'alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id,
        'thickness_mm' => 0.75, 'diameter_mm' => 400, 'cast_type' => null,
    ]);

    fillCircle(Livewire::test(Materials::class), $this->alloy, $this->temper, '0.75', '400')
        ->call('save')
        ->assertHasErrors('duplicate')
        ->assertSee('tanpa jenis cor')
        ->assertSee($untyped->code);

    expect(Material::count())->toBe(1);
});

it('mengizinkan bahan lama yang jenis cornya kosong tetap kosong saat diedit, dan mengisinya kemudian', function () {
    $untyped = Material::factory()->create([
        'alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id,
        'thickness_mm' => 0.75, 'diameter_mm' => 400, 'cast_type' => null,
    ]);

    Livewire::test(Materials::class)
        ->call('edit', $untyped->id)
        ->set('notes', 'diperiksa gudang')
        ->call('save')
        ->assertHasNoErrors();

    expect($untyped->fresh()->code)->toBe('1100-H0-0.75x400');

    Livewire::test(Materials::class)
        ->call('edit', $untyped->id)
        ->set('cast_type', 'DC')
        ->call('save')
        ->assertHasNoErrors();

    expect($untyped->fresh()->code)->toBe('1100-H0-0.75x400-DC')
        ->and($untyped->fresh()->display_name)->toBe('0,75 × 400 · 1100 H0 · DC');
});

it('mewajibkan ukuran sesuai bentuk', function () {
    Livewire::test(Materials::class)
        ->call('create')
        ->set('form', 'rectangle')
        ->set('alloy_id', $this->alloy->id)
        ->set('temper_id', $this->temper->id)
        ->set('thickness_mm', '2')
        ->call('save')
        ->assertHasErrors(['width_mm', 'length_mm'])
        ->assertHasNoErrors('diameter_mm');
});

it('menolak spesifikasi kembar dengan pesan yang menunjuk bahan lama', function () {
    fillCircle(Livewire::test(Materials::class), $this->alloy, $this->temper)->call('save');

    fillCircle(Livewire::test(Materials::class), $this->alloy, $this->temper)
        ->call('save')
        ->assertHasErrors('duplicate')
        ->assertSee('1100-H0-0.70x195-CC');

    expect(Material::count())->toBe(1);
});

it('menyimpan berat manual dari timbangan dan mengembalikannya ke rumus', function () {
    fillCircle(Livewire::test(Materials::class), $this->alloy, $this->temper)
        ->set('weight_override', true)
        ->set('weight_per_piece_kg', '0.0600')
        ->call('save')
        ->assertHasNoErrors();

    $material = Material::first();
    expect((float) $material->weight_per_piece_kg)->toBe(0.06)->and($material->weight_override)->toBeTrue();

    Livewire::test(Materials::class)
        ->call('edit', $material->id)
        ->assertSet('weight_per_piece_kg', '0.0600')
        ->set('weight_override', false)
        ->call('save')
        ->assertHasNoErrors();

    expect((float) $material->fresh()->weight_per_piece_kg)->toBe(0.0564);
});

it('memfilter bahan berdasarkan alloy, bentuk, dan tebal', function () {
    $other = Alloy::factory()->create(['code' => '3003']);
    Material::factory()->create(['alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id, 'thickness_mm' => 0.5, 'diameter_mm' => 300]);
    Material::factory()->create(['alloy_id' => $other->id, 'temper_id' => $this->temper->id, 'thickness_mm' => 0.8, 'diameter_mm' => 300]);

    Livewire::test(Materials::class)
        ->assertSee('0,50 × 300 · 1100 H0')->assertSee('0,80 × 300 · 3003 H0')
        ->set('alloyFilter', (string) $this->alloy->id)
        ->assertSee('1100 H0')->assertDontSee('3003 H0')
        ->set('alloyFilter', '')->set('thicknessFilter', '0.8')
        ->assertSee('3003 H0')->assertDontSee('1100 H0')
        ->set('thicknessFilter', '')->set('formFilter', 'coil')
        ->assertDontSee('1100 H0');
});

it('memfilter bahan berdasarkan gudang dan kelas pemakaian', function () {
    $fast = Material::factory()->create(['alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id, 'thickness_mm' => 0.5, 'diameter_mm' => 300]);
    Material::factory()->create(['alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id, 'thickness_mm' => 0.8, 'diameter_mm' => 300]);
    MaterialStockParam::factory()->create(['material_id' => $fast->id, 'movement_class' => 'fast']);

    Livewire::test(Materials::class)
        ->set('classFilter', 'fast')
        ->assertSee('0,50 × 300')->assertDontSee('0,80 × 300');
});

it('tidak menghapus bahan yang sudah ada di BOM', function () {
    actingAs(userWithRole(Role::SuperUser));
    $material = Material::factory()->create(['alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id]);
    ProductComponent::factory()->create(['material_id' => $material->id]);

    Livewire::test(Materials::class)
        ->call('delete', $material->id)
        ->assertDispatched('toast', message: 'Sudah dipakai, tidak bisa dihapus. Nonaktifkan saja.', kind: 'error');

    expect(Material::find($material->id))->not->toBeNull();
});

it('mengatur parameter stok bahan per gudang dengan satu baris per gudang', function () {
    $material = Material::factory()->create(['alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id]);
    $warehouse = Warehouse::factory()->create();
    $supplier = Supplier::factory()->create();

    $component = Livewire::test(MaterialDetail::class, ['material' => $material])
        ->call('create')
        ->set('warehouse_id', $warehouse->id)
        ->set('movement_class', 'fast')
        ->set('buffer_kg', '5000')
        ->set('order_multiple_kg', '2500')
        ->set('preferred_supplier_id', $supplier->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(MaterialStockParam::where('material_id', $material->id)->count())->toBe(1);

    $component->call('create')
        ->set('warehouse_id', $warehouse->id)
        ->call('save')
        ->assertHasErrors('warehouse_id');
});

it('menampilkan produk pemakai di detail bahan', function () {
    $material = Material::factory()->create(['alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id]);
    $product = Product::factory()->create(['name' => 'Panci Uji']);
    ProductComponent::factory()->create(['material_id' => $material->id, 'product_id' => $product->id]);

    get(route('master.materials.show', $material))->assertOk()->assertSee('Panci Uji');
});

it('membuat produk lalu mengisi BOM per divisi dan menghitung kg per unit', function () {
    $category = ProductCategory::factory()->create();
    $division = Division::factory()->create();

    Livewire::test(Products::class)
        ->call('create')
        ->set('form.code', 'pc-50')
        ->set('form.name', 'panci 50')
        ->set('form.category_id', (string) $category->id)
        ->set('form.name_status', 'usulan')
        ->call('save')
        ->assertHasNoErrors();

    $product = Product::where('code', 'PC-50')->first();
    $body = Material::factory()->create(['alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);

    expect($product->name)->toBe('PANCI 50')->and($product->divisions)->toHaveCount(0);

    Livewire::test(ProductDetail::class, ['product' => $product])
        ->call('create')
        ->assertDispatched('toast', message: 'Tambahkan divisi pembuat produk dulu.', kind: 'error')
        ->call('addDivision', $division->id)
        ->call('create')
        ->set('component', 'body')
        ->set('material_id', $body->id)
        ->set('pieces_per_unit', '2')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('0,4488 kg');

    expect($product->fresh()->divisions->pluck('id')->all())->toBe([$division->id]);

    Livewire::test(ProductDetail::class, ['product' => $product])
        ->call('create')
        ->set('component', 'body')
        ->set('material_id', $body->id)
        ->set('pieces_per_unit', '1')
        ->call('save')
        ->assertHasErrors('material_id');
});

it('memisahkan BOM per divisi dan menyalinnya ke divisi lain yang masih kosong', function () {
    $aa = Division::factory()->create(['code' => 'AA-UJI']);
    $a3 = Division::factory()->create(['code' => 'A3-UJI']);
    $product = Product::factory()->create(['name' => 'DANDANG EKONOMI 36']);
    $material = Material::factory()->create(['alloy_id' => $this->alloy->id, 'temper_id' => $this->temper->id]);
    ProductComponent::factory()->create(['product_id' => $product->id, 'division_id' => $aa->id, 'material_id' => $material->id, 'pieces_per_unit' => 2]);

    expect($product->divisions()->pluck('code')->all())->toBe(['AA-UJI']);

    $page = Livewire::test(ProductDetail::class, ['product' => $product])
        ->assertSee('AA-UJI')
        ->call('addDivision', $a3->id)
        ->assertSet('divisionId', $a3->id)
        ->assertSee('BOM A3-UJI masih kosong')
        ->call('copyBom', $aa->id)
        ->assertDispatched('toast', message: '1 komponen disalin ke A3-UJI.');

    expect(ProductComponent::where('product_id', $product->id)->where('division_id', $a3->id)->value('pieces_per_unit'))->toBe('2.00');

    $page->call('copyBom', $aa->id)
        ->assertDispatched('toast', message: 'BOM divisi ini sudah ada isinya. Hapus dulu bila ingin menyalin ulang.', kind: 'error');

    expect(ProductComponent::where('product_id', $product->id)->count())->toBe(2);
});

it('mencari produk lewat nama lama dan kode barang jadi, dan menolak nama yang sudah jadi alias', function () {
    $dandang = Product::factory()->create(['name' => 'DANDANG EKONOMI 36', 'code' => 'DANDANG-EKONOMI-36']);
    Product::factory()->create(['name' => 'PANCI TD 16', 'code' => 'PANCI-TD-16']);
    ProductAlias::factory()->create(['product_id' => $dandang->id, 'alias' => 'PC.EKO 36']);
    ProductAlias::factory()->create(['product_id' => $dandang->id, 'alias' => 'DANDANG EKONOMI (B) 36 CM', 'sales_code' => 'DEKOB36']);

    Livewire::test(Products::class)
        ->set('search', 'eko 36')
        ->assertSee('DANDANG EKONOMI 36')
        ->assertDontSee('PANCI TD 16')
        ->set('search', 'dekob36')
        ->assertSee('DANDANG EKONOMI 36')
        ->assertDontSee('PANCI TD 16');

    Livewire::test(Products::class)
        ->call('create')
        ->set('form.code', 'PC-EKO-36')
        ->set('form.name', 'pc.eko 36')
        ->set('form.category_id', (string) ProductCategory::factory()->create()->id)
        ->call('save')
        ->assertHasErrors('form.name')
        ->set('form.name', 'dandang ekonomi 36')
        ->call('save')
        ->assertHasErrors('form.name');
});
