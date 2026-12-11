<?php

use App\Enums\ProductComponentType;
use App\Enums\Role;
use App\Livewire\Transaksi\IssueForm;
use App\Models\Division;
use App\Models\Issue;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductComponent;
use App\Models\Warehouse;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $this->division = Division::factory()->create(['warehouse_id' => $this->warehouse->id]);
    $this->product = Product::factory()->create(['name' => 'DANDANG EKONOMI 18']);
    $this->strainerMaterial = Material::factory()->create();
    $this->lidMaterial = Material::factory()->create();
    $this->otherMaterial = Material::factory()->create();

    ProductComponent::factory()->create([
        'product_id' => $this->product->id, 'division_id' => $this->division->id,
        'component' => ProductComponentType::Strainer, 'material_id' => $this->strainerMaterial->id,
    ]);
    ProductComponent::factory()->create([
        'product_id' => $this->product->id, 'division_id' => $this->division->id,
        'component' => ProductComponentType::Lid, 'material_id' => $this->lidMaterial->id,
    ]);

    actingAs(userWithRole(Role::User));

    $this->form = fn () => Livewire::test(IssueForm::class)
        ->set('header.doc_date', '2026-12-02')
        ->set('header.warehouse_id', (string) $this->warehouse->id)
        ->set('header.division_id', (string) $this->division->id);
});

it('menampilkan komponen sesuai BOM produk yang dipilih di divisi header', function () {
    $page = ($this->form)()->set('lines.0.product_id', (string) $this->product->id);

    expect($page->instance()->componentOptions($page->get('lines.0')))
        ->toBe(['strainer' => 'Sarangan', 'lid' => 'Tutup']);
});

it('tidak menawarkan komponen sebelum produk dipilih atau bila divisi lain tidak punya BOM', function () {
    $page = ($this->form)();

    expect($page->instance()->componentOptions($page->get('lines.0')))->toBe([]);

    $otherDivision = Division::factory()->create(['warehouse_id' => $this->warehouse->id]);
    $this->product->divisions()->attach($otherDivision->id);

    $page->set('header.division_id', (string) $otherDivision->id)
        ->set('lines.0.product_id', (string) $this->product->id);

    expect($page->instance()->componentOptions($page->get('lines.0')))->toBe([]);
});

it('mengisi bahan otomatis bila komponen punya satu bahan di BOM', function () {
    ($this->form)()
        ->set('lines.0.product_id', (string) $this->product->id)
        ->set('lines.0.component', 'strainer')
        ->assertSet('lines.0.material_id', $this->strainerMaterial->id);
});

it('tidak menimpa bahan yang sudah benar, dan membiarkan bahan pilihan user bila komponen punya beberapa bahan', function () {
    $secondStrainer = Material::factory()->create();
    ProductComponent::factory()->create([
        'product_id' => $this->product->id, 'division_id' => $this->division->id,
        'component' => ProductComponentType::Strainer, 'material_id' => $secondStrainer->id,
    ]);

    ($this->form)()
        ->set('lines.0.product_id', (string) $this->product->id)
        ->set('lines.0.component', 'strainer')
        ->assertSet('lines.0.material_id', '');

    ($this->form)()
        ->set('lines.0.product_id', (string) $this->product->id)
        ->set('lines.0.material_id', $secondStrainer->id)
        ->set('lines.0.component', 'strainer')
        ->assertSet('lines.0.material_id', $secondStrainer->id);
});

it('mengosongkan komponen saat produk diganti ke produk yang tidak punya komponen itu', function () {
    $emptyProduct = Product::factory()->create();
    $emptyProduct->divisions()->attach($this->division->id);

    ($this->form)()
        ->set('lines.0.product_id', (string) $this->product->id)
        ->set('lines.0.component', 'lid')
        ->set('lines.0.product_id', (string) $emptyProduct->id)
        ->assertSet('lines.0.component', '');
});

it('memberi peringatan tetapi tetap menyimpan bahan pengganti di luar BOM', function () {
    $page = ($this->form)()
        ->set('lines.0.product_id', (string) $this->product->id)
        ->set('lines.0.component', 'strainer')
        ->set('lines.0.material_id', $this->otherMaterial->id)
        ->set('lines.0.issued_kg', '10');

    $page->assertSee('Bahan ini bukan bahan BOM untuk komponen Sarangan');

    $page->call('save')->assertHasNoErrors();

    $line = Issue::firstOrFail()->lines()->firstOrFail();

    expect($line->component)->toBe(ProductComponentType::Strainer)
        ->and($line->material_id)->toBe($this->otherMaterial->id)
        ->and($line->product_id)->toBe($this->product->id);
});

it('tidak memberi peringatan bila bahan sesuai BOM', function () {
    ($this->form)()
        ->set('lines.0.product_id', (string) $this->product->id)
        ->set('lines.0.component', 'lid')
        ->assertSet('lines.0.material_id', $this->lidMaterial->id)
        ->assertDontSee('bukan bahan BOM');
});

it('menolak komponen tanpa produk atau komponen yang tidak ada di BOM', function () {
    ($this->form)()
        ->set('lines.0.material_id', $this->lidMaterial->id)
        ->set('lines.0.issued_kg', '5')
        ->set('lines.0.component', 'lid')
        ->call('save')
        ->assertDispatched('toast', message: 'Komponen hanya bisa dipilih bila produknya diisi.', kind: 'error');

    ($this->form)()
        ->set('lines.0.material_id', $this->lidMaterial->id)
        ->set('lines.0.issued_kg', '5')
        ->set('lines.0.product_id', (string) $this->product->id)
        ->set('lines.0.component', 'handle')
        ->call('save')
        ->assertDispatched('toast', message: 'Komponen yang dipilih tidak ada di BOM produk ini untuk divisi ini.', kind: 'error');

    expect(Issue::count())->toBe(0);
});

it('mengosongkan komponen saat gudang atau divisi diganti', function () {
    $page = ($this->form)()
        ->set('lines.0.product_id', (string) $this->product->id)
        ->set('lines.0.component', 'lid');

    $otherDivision = Division::factory()->create(['warehouse_id' => $this->warehouse->id]);

    $page->set('header.division_id', (string) $otherDivision->id)
        ->assertSet('lines.0.product_id', '')
        ->assertSet('lines.0.component', '');
});
