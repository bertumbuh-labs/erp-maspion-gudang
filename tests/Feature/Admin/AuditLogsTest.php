<?php

use App\Enums\Role;
use App\Livewire\Admin\AuditLogs;
use App\Livewire\Admin\Users;
use App\Models\Alloy;
use App\Models\AuditLog;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductComponent;
use App\Models\Supplier;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('hanya administrator yang bisa membuka Log audit', function () {
    get('/admin/audit')->assertRedirect('/login');

    actingAs(userWithRole(Role::User));
    get('/admin/audit')->assertForbidden();

    actingAs(userWithRole(Role::SuperUser));
    get('/admin/audit')->assertForbidden();

    actingAs(administrator());
    get('/admin/audit')->assertOk()->assertSee('Log audit');
});

it('menu Log audit hanya terlihat oleh administrator', function () {
    actingAs(userWithRole(Role::SuperUser));
    get('/dashboard')->assertOk()->assertDontSee('Log audit');

    actingAs(administrator());
    get('/dashboard')->assertOk()->assertSee('Log audit');
});

it('menyaring log berdasarkan user, aksi, tabel, id, dan tanggal', function () {
    $admin = administrator();
    $other = userWithRole(Role::SuperUser);
    $old = AuditLog::create(['user_id' => $other->id, 'action' => 'delete', 'table_name' => 'md_suppliers', 'record_id' => 7, 'created_at' => '2026-01-10 10:00:00']);
    $recent = AuditLog::create(['user_id' => $admin->id, 'action' => 'update', 'table_name' => 'md_materials', 'record_id' => 3, 'created_at' => '2026-12-01 10:00:00']);
    actingAs($admin);

    $shows = fn (AuditLog ...$expected) => fn ($logs) => $logs->pluck('id')->intersect([$old->id, $recent->id])->sort()->values()->all() === collect($expected)->pluck('id')->sort()->values()->all();

    Livewire::test(AuditLogs::class)
        ->assertViewHas('logs', $shows($old, $recent))
        ->set('userId', (string) $other->id)->assertViewHas('logs', $shows($old))
        ->set('userId', '')->set('action', 'update')->assertViewHas('logs', $shows($recent))
        ->set('action', '')->set('table', 'md_suppliers')->assertViewHas('logs', $shows($old))
        ->set('table', '')->set('recordId', '3')->assertViewHas('logs', $shows($recent))
        ->set('recordId', '')->set('from', '2026-12-01')->assertViewHas('logs', $shows($recent))
        ->set('from', '')->set('to', '2026-06-01')->assertViewHas('logs', $shows($old))
        ->call('resetFilters')->assertViewHas('logs', $shows($old, $recent));
});

it('menampilkan isi sebelum dan sesudah perubahan', function () {
    $admin = administrator();
    AuditLog::create(['user_id' => $admin->id, 'action' => 'update', 'table_name' => 'md_materials', 'record_id' => 3, 'old_values' => ['buffer_kg' => '100'], 'new_values' => ['buffer_kg' => '250']]);
    actingAs($admin);

    Livewire::test(AuditLogs::class)->assertSee('buffer_kg')->assertSee('100')->assertSee('250');
});

it('menolak panggilan Livewire dari user tanpa izin audit.view', function () {
    actingAs(userWithRole(Role::SuperUser));

    Livewire::test(AuditLogs::class)->assertForbidden();
});

it('mencatat tambah, ubah, dan hapus master data beserta pelakunya', function () {
    $admin = administrator();
    actingAs($admin);

    $supplier = Supplier::factory()->create();
    $supplier->update(['name' => 'Nama Baru']);
    $supplier->delete();

    $actions = AuditLog::where('table_name', 'md_suppliers')->where('record_id', $supplier->id)->orderBy('id')->get();

    expect($actions->pluck('action')->all())->toBe(['create', 'update', 'delete'])
        ->and($actions->pluck('user_id')->unique()->all())->toBe([$admin->id])
        ->and($actions[1]->new_values)->toBe(['name' => 'Nama Baru']);
});

it('mencatat perubahan bahan, alloy, produk, BOM, alias, dan parameter stok', function () {
    actingAs(administrator());

    $material = Material::factory()->create();
    Alloy::factory()->create();
    $product = Product::factory()->create();
    $component = ProductComponent::factory()->create(['product_id' => $product->id, 'material_id' => $material->id]);
    $alias = ProductAlias::factory()->create(['product_id' => $product->id]);
    $param = MaterialStockParam::factory()->create(['material_id' => $material->id]);

    $component->update(['pieces_per_unit' => 9]);
    $alias->delete();
    $param->update(['buffer_kg' => 777]);

    foreach (['md_materials', 'md_alloys', 'md_products', 'md_product_components', 'md_product_aliases', 'md_material_stock_params'] as $table) {
        expect(AuditLog::where('table_name', $table)->where('action', 'create')->exists())->toBeTrue("{$table} create");
    }

    expect(AuditLog::where('table_name', 'md_product_components')->where('action', 'update')->exists())->toBeTrue()
        ->and(AuditLog::where('table_name', 'md_product_aliases')->where('action', 'delete')->exists())->toBeTrue()
        ->and(AuditLog::where('table_name', 'md_material_stock_params')->where('action', 'update')->exists())->toBeTrue();
});

it('mencatat perubahan akun user tanpa pernah menulis password', function () {
    $admin = administrator();
    $target = userWithRole(Role::User);
    actingAs($admin);

    Livewire::test(Users::class)
        ->call('resetPassword', $target->id)
        ->call('deactivate', $target->id)
        ->call('activate', $target->id);

    $logs = AuditLog::where('table_name', 'users')->where('record_id', $target->id)->where('action', 'update')->orderBy('id')->get();

    expect($logs)->toHaveCount(3)
        ->and($logs[0]->new_values['password'])->toBe('[disembunyikan]')
        ->and($logs[0]->old_values['password'])->toBe('[disembunyikan]')
        ->and($logs[1]->new_values)->toHaveKey('is_active', false)
        ->and($logs[2]->new_values)->toHaveKey('is_active', true)
        ->and($logs->every(fn (AuditLog $log) => $log->user_id === $admin->id))->toBeTrue()
        ->and(json_encode(AuditLog::all()->toArray()))->not->toContain('$2y$');
});

it('mencatat perubahan level user dan penugasan gudang', function () {
    $admin = administrator();
    $target = userWithRole(Role::User, ['name' => 'Budi', 'username' => 'budi']);
    actingAs($admin);

    Livewire::test(Users::class)
        ->call('edit', $target->id)
        ->set('role', Role::SuperUser->value)
        ->call('save');

    $role = AuditLog::where('table_name', 'users')->where('record_id', $target->id)->where('new_values->role', 'super_user')->sole();

    expect($role->old_values['role'])->toBe('user')
        ->and($role->user_id)->toBe($admin->id);
});

it('tidak mencatat perubahan preferensi tampilan user', function () {
    $user = userWithRole(Role::User);
    actingAs($user);

    $before = AuditLog::count();
    $user->forceFill(['weight_unit' => 'ton', 'last_login_at' => now()])->save();

    expect(AuditLog::count())->toBe($before);
});

it('menolak TRUNCATE pada log audit', function () {
    AuditLog::create(['action' => 'create', 'table_name' => 'md_suppliers', 'record_id' => 1]);

    expect(fn () => DB::transaction(fn () => DB::statement('TRUNCATE trx_audit_logs')))
        ->toThrow(QueryException::class, 'TRUNCATE tidak diizinkan')
        ->and(fn () => DB::transaction(fn () => DB::statement('TRUNCATE users CASCADE')))
        ->toThrow(QueryException::class, 'TRUNCATE tidak diizinkan')
        ->and(AuditLog::count())->toBeGreaterThan(0);
});

it('mengizinkan reset menyeluruh lewat master:reset --semua dan mencatat resetnya', function () {
    Material::factory()->create();
    expect(AuditLog::count())->toBeGreaterThan(0);

    $this->artisan('master:reset', ['--semua' => true, '--force' => true])->assertSuccessful();

    $log = AuditLog::sole();

    expect($log->action)->toBe('reset')->and($log->table_name)->toBe('master+transaksi');
});
