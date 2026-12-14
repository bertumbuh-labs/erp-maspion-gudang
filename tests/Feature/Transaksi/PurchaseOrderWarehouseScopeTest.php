<?php

use App\Enums\DocumentStatus;
use App\Enums\Role;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Livewire\Transaksi\PurchaseOrderIndex;
use App\Models\Division;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->blg = Warehouse::factory()->create(['code' => 'BLG']);
    $this->divisionAa = Division::factory()->create(['warehouse_id' => $this->aa->id]);
    $this->divisionBlg = Division::factory()->create(['warehouse_id' => $this->blg->id]);
    $this->supplier = Supplier::factory()->create(['code' => 'YOTO']);
    $this->material = Material::factory()->create();
    $this->aaUser = userWithRole(Role::User, ['warehouse_id' => $this->aa->id]);

    $this->po = PurchaseOrder::create([
        'supplier_id' => $this->supplier->id, 'contract_no' => 'SLPT260915', 'doc_date' => '2026-08-19',
        'currency' => 'USD', 'notes' => 'Catatan asli',
    ]);
    $this->aaLine = $this->po->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id, 'ordered_kg' => 30000]);
    $this->blgLine = $this->po->lines()->create(['line_no' => 2, 'division_id' => $this->divisionBlg->id, 'material_id' => $this->material->id, 'ordered_kg' => 10000]);
});

function editPo(): Testable
{
    return Livewire::test(PurchaseOrderForm::class, ['document' => test()->po->id]);
}

it('mengizinkan user gudang mengubah baris gudangnya sendiri', function () {
    actingAs($this->aaUser);

    editPo()->set('lines.0.ordered_kg', '35000')->call('save')->assertHasNoErrors();

    expect((float) $this->aaLine->refresh()->ordered_kg)->toBe(35000.0);
});

it('mengabaikan perubahan pada baris gudang lain meskipun dikirim dari browser', function () {
    actingAs($this->aaUser);

    editPo()->set('lines.1.ordered_kg', '1')->set('lines.1.division_id', (string) $this->divisionAa->id)->call('save');

    expect((float) $this->blgLine->refresh()->ordered_kg)->toBe(10000.0)
        ->and($this->blgLine->division_id)->toBe($this->divisionBlg->id);
});

it('tidak menghapus baris gudang lain dan menolak menghapusnya lewat tombol hapus', function () {
    actingAs($this->aaUser);

    editPo()->call('removeLine', 1)->assertForbidden();

    editPo()->set('lines', [editPo()->get('lines.0')])->call('save');

    expect($this->po->lines()->whereKey($this->blgLine->id)->exists())->toBeTrue();
});

it('hanya mengizinkan menambah baris untuk divisi gudangnya', function () {
    actingAs($this->aaUser);

    $page = editPo()->call('addLine')
        ->set('lines.2.line_no', '3')
        ->set('lines.2.division_id', (string) $this->divisionBlg->id)
        ->set('lines.2.material_id', $this->material->id)
        ->set('lines.2.ordered_kg', '500')
        ->call('save')
        ->assertDispatched('toast', message: 'Anda hanya bisa mengisi baris untuk divisi di gudang Anda sendiri.', kind: 'error');

    expect($this->po->lines()->count())->toBe(2);

    $page->set('lines.2.division_id', (string) $this->divisionAa->id)->call('save')->assertHasNoErrors();

    expect($this->po->lines()->count())->toBe(3);
});

it('menolak mengubah header, dan menolak memfinalkan, dari user gudang', function () {
    actingAs($this->aaUser);

    editPo()->set('header.notes', 'Diubah user gudang')->set('lines.0.ordered_kg', '31000')->call('save');

    expect($this->po->refresh()->notes)->toBe('Catatan asli')
        ->and((float) $this->aaLine->refresh()->ordered_kg)->toBe(31000.0);

    editPo()->call('post')->assertForbidden();
});

it('membolehkan user gudang membuka form PO baru dan melihat tombol buat', function () {
    actingAs($this->aaUser);

    get(route('trx.orders.create'))->assertOk();

    Livewire::test(PurchaseOrderIndex::class)->assertSee('Buat order');
});

function newPoAsWarehouseUser(array $overrides = []): Testable
{
    $test = test();

    return Livewire::test(PurchaseOrderForm::class)
        ->set('header.supplier_id', (string) $test->supplier->id)
        ->set('header.contract_no', $overrides['contract_no'] ?? 'SLPT269999')
        ->set('header.currency', 'USD')
        ->set('lines.0.line_no', '1')
        ->set('lines.0.division_id', (string) ($overrides['division_id'] ?? $test->divisionAa->id))
        ->set('lines.0.material_id', $test->material->id)
        ->set('lines.0.ordered_kg', '5000');
}

it('membuat PO baru dari user gudang sebagai draft dengan baris gudangnya sendiri', function () {
    actingAs($this->aaUser);

    newPoAsWarehouseUser()->call('save')->assertHasNoErrors();

    $order = PurchaseOrder::where('contract_no', 'SLPT269999')->sole();

    expect($order->status)->toBe(DocumentStatus::Draft)
        ->and($order->lines()->count())->toBe(1)
        ->and($order->lines()->first()->division_id)->toBe($this->divisionAa->id);
});

it('menolak PO baru dari user gudang yang berisi baris gudang lain', function () {
    actingAs($this->aaUser);

    newPoAsWarehouseUser(['division_id' => $this->divisionBlg->id])
        ->call('save')
        ->assertDispatched('toast', message: 'Anda hanya bisa mengisi baris untuk divisi di gudang Anda sendiri.', kind: 'error');

    expect(PurchaseOrder::where('contract_no', 'SLPT269999')->exists())->toBeFalse();
});

it('menolak memfinalkan PO yang baru dibuat user gudang, dan mengunci header sesudahnya', function () {
    actingAs($this->aaUser);

    $page = newPoAsWarehouseUser()->call('save');
    $order = PurchaseOrder::where('contract_no', 'SLPT269999')->sole();

    $page->call('post')->assertForbidden();

    Livewire::test(PurchaseOrderForm::class, ['document' => $order->id])
        ->set('header.notes', 'Diubah')
        ->call('save');

    expect($order->refresh()->status)->toBe(DocumentStatus::Draft)
        ->and($order->notes)->toBeNull();
});

it('menolak nomor kontrak yang sudah ada dan mengarahkan ke PO yang ada', function () {
    actingAs($this->aaUser);

    newPoAsWarehouseUser(['contract_no' => 'SLPT260915'])
        ->call('save')
        ->assertHasErrors(['header.contract_no'])
        ->assertSee('Nomor kontrak ini sudah ada')
        ->assertSee(route('trx.orders.edit', ['document' => $this->po->id]), false);

    expect(PurchaseOrder::where('contract_no', 'SLPT260915')->count())->toBe(1);
});

it('membolehkan user tanpa gudang dan super user mengubah header, semua baris, dan memfinalkan', function (Role $role) {
    actingAs(userWithRole($role));

    editPo()
        ->set('header.notes', 'Diubah')
        ->set('lines.1.ordered_kg', '12000')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->po->refresh()->notes)->toBe('Diubah')
        ->and((float) $this->blgLine->refresh()->ordered_kg)->toBe(12000.0);

    editPo()->call('post')->assertHasNoErrors();

    expect($this->po->refresh()->doc_no)->toStartWith('PO-');
})->with([Role::User, Role::SuperUser]);

it('menampilkan baris gudang lain terkunci di layar', function () {
    actingAs($this->aaUser);

    editPo()->assertSee('Baris gudang lain, terkunci')->assertSee('Header hanya bisa diubah');
});

it('menampilkan keterangan bila gudang user belum punya divisi', function () {
    $emptyWarehouse = Warehouse::factory()->create(['code' => 'KOSONG']);
    actingAs(userWithRole(Role::User, ['warehouse_id' => $emptyWarehouse->id]));

    editPo()->call('addLine')->assertSee('Gudang Anda belum punya divisi');
});
