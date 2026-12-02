<?php

use App\Enums\Role;
use App\Livewire\Master\Alloys;
use App\Livewire\Master\Divisions;
use App\Livewire\Master\Suppliers;
use App\Livewire\Master\Warehouses;
use App\Models\Alloy;
use App\Models\Division;
use App\Models\Material;
use App\Models\Supplier;
use App\Models\Warehouse;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('mewajibkan login dan menampilkan halaman master untuk semua level', function (string $path) {
    get($path)->assertRedirect('/login');

    foreach ([Role::User, Role::SuperUser, Role::Administrator] as $role) {
        actingAs(userWithRole($role));
        get($path)->assertOk();
    }
})->with([
    '/master', '/master/bahan', '/master/produk', '/master/supplier', '/master/gudang',
    '/master/divisi', '/master/mesin', '/master/alloy', '/master/temper', '/master/kelompok-produk',
]);

it('menambah gudang dengan kode huruf besar dan mengisi created_by', function () {
    $user = userWithRole(Role::User);
    actingAs($user);

    Livewire::test(Warehouses::class)
        ->call('create')
        ->set('form.code', ' zz1 ')
        ->set('form.name', 'Gudang Uji')
        ->call('save')
        ->assertHasNoErrors();

    $warehouse = Warehouse::where('code', 'ZZ1')->first();
    expect($warehouse)->not->toBeNull()
        ->and($warehouse->created_by)->toBe($user->id)
        ->and($warehouse->is_active)->toBeTrue();
});

it('menolak kode gudang kembar tetapi mengizinkan kode milik baris yang dihapus', function () {
    actingAs(userWithRole(Role::SuperUser));
    Warehouse::factory()->create(['code' => 'DUP']);

    Livewire::test(Warehouses::class)
        ->call('create')->set('form.code', 'dup')->set('form.name', 'Lain')->call('save')
        ->assertHasErrors('form.code');

    Warehouse::where('code', 'DUP')->first()->delete();

    Livewire::test(Warehouses::class)
        ->call('create')->set('form.code', 'DUP')->set('form.name', 'Baru')->call('save')
        ->assertHasNoErrors();
});

it('mengedit tanpa mengeluh kode sendiri kembar', function () {
    actingAs(userWithRole(Role::User));
    $warehouse = Warehouse::factory()->create(['code' => 'EDT', 'name' => 'Lama']);

    Livewire::test(Warehouses::class)
        ->call('edit', $warehouse->id)
        ->assertSet('form.code', 'EDT')
        ->set('form.name', 'Baru')
        ->call('save')
        ->assertHasNoErrors();

    expect($warehouse->fresh()->name)->toBe('Baru');
});

it('menonaktifkan dan mengaktifkan, daftar default hanya menampilkan yang aktif', function () {
    actingAs(userWithRole(Role::User));
    $warehouse = Warehouse::factory()->create(['code' => 'OFF']);

    Livewire::test(Warehouses::class)
        ->assertSee('OFF')
        ->call('toggleActive', $warehouse->id)
        ->assertDontSee('OFF')
        ->set('status', 'inactive')
        ->assertSee('OFF');

    expect($warehouse->fresh()->is_active)->toBeFalse();
});

it('hanya super user ke atas yang bisa menghapus, dan hanya master yang belum dipakai', function () {
    $unused = Warehouse::factory()->create();
    $used = Warehouse::factory()->create();
    Division::factory()->create(['warehouse_id' => $used->id]);

    actingAs(userWithRole(Role::User));
    Livewire::test(Warehouses::class)->call('delete', $unused->id)->assertForbidden();

    actingAs(userWithRole(Role::SuperUser));
    Livewire::test(Warehouses::class)
        ->call('delete', $used->id)
        ->assertDispatched('toast', message: 'Sudah dipakai, tidak bisa dihapus. Nonaktifkan saja.', kind: 'error')
        ->call('delete', $unused->id);

    expect(Warehouse::find($unused->id))->toBeNull()
        ->and(Warehouse::withTrashed()->find($unused->id))->not->toBeNull()
        ->and(Warehouse::find($used->id))->not->toBeNull();
});

it('menyimpan tulisan PO divisi sebagai daftar', function () {
    actingAs(userWithRole(Role::User));
    $warehouse = Warehouse::factory()->create();

    Livewire::test(Divisions::class)
        ->call('create')
        ->set('form.code', 'DIV-X')
        ->set('form.name', 'Divisi X')
        ->set('form.warehouse_id', (string) $warehouse->id)
        ->set('form.po_aliases', 'AA, AMI ,SS')
        ->call('save')
        ->assertHasNoErrors();

    expect(Division::where('code', 'DIV-X')->first()->po_aliases)->toBe(['AA', 'AMI', 'SS']);
});

it('menyimpan supplier di bawah supplier lain dan menampilkan CNY sebagai RMB', function () {
    actingAs(userWithRole(Role::User));
    $parent = Supplier::factory()->create(['code' => 'PARENT']);

    Livewire::test(Suppliers::class)
        ->call('create')
        ->set('form.code', 'child')
        ->set('form.name', 'Anak')
        ->set('form.country', 'cn')
        ->set('form.type', 'import')
        ->set('form.currency', 'CNY')
        ->set('form.lead_time_days', '120')
        ->set('form.parent_supplier_id', (string) $parent->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('RMB');

    $child = Supplier::where('code', 'CHILD')->first();
    expect($child->parent_supplier_id)->toBe($parent->id)
        ->and($child->country)->toBe('CN')
        ->and($child->lead_time_days)->toBe(120);
});

it('mengekspor daftar sebagai CSV', function () {
    actingAs(userWithRole(Role::User));
    Warehouse::factory()->create(['code' => 'CSV1', 'name' => 'Gudang CSV']);

    Livewire::test(Warehouses::class)
        ->call('export')
        ->assertFileDownloaded();
});

it('hanya administrator yang boleh menghitung ulang berat dari halaman alloy', function () {
    $alloy = Alloy::factory()->create(['density' => 2.70]);
    $material = Material::factory()->create(['alloy_id' => $alloy->id, 'thickness_mm' => 0.7, 'diameter_mm' => 195]);
    $alloy->update(['density' => 2.73]);

    actingAs(userWithRole(Role::SuperUser));
    Livewire::test(Alloys::class)->call('recalculateWeights', $alloy->id)->assertForbidden();

    actingAs(administrator());
    Livewire::test(Alloys::class)->call('recalculateWeights', $alloy->id)->assertDispatched('toast');

    expect((float) $material->fresh()->weight_per_piece_kg)->toBe(0.0571);
});
