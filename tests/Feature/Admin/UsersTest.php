<?php

use App\Enums\Role;
use App\Livewire\Admin\Users;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('hanya administrator yang bisa membuka Kelola user', function () {
    get('/admin/users')->assertRedirect('/login');

    actingAs(userWithRole(Role::User));
    get('/admin/users')->assertForbidden();

    actingAs(userWithRole(Role::SuperUser));
    get('/admin/users')->assertForbidden();

    actingAs(administrator());
    get('/admin/users')->assertOk()->assertSee('Kelola user');
});

it('menu Kelola user hanya terlihat oleh administrator', function () {
    actingAs(userWithRole(Role::SuperUser));
    get('/dashboard')->assertOk()->assertDontSee('Kelola user');

    actingAs(administrator());
    get('/dashboard')->assertOk()->assertSee('Kelola user');
});

it('menampilkan kolom nama, username, level, gudang, status, dan login terakhir', function () {
    $warehouse = Warehouse::create(['code' => 'AA', 'name' => 'Gudang AA']);
    userWithRole(Role::User, ['name' => 'Budi Gudang', 'username' => 'budi', 'warehouse_id' => $warehouse->id]);
    actingAs(administrator());

    Livewire::test(Users::class)
        ->assertSee(['Nama', 'Username', 'Level', 'Gudang', 'Status', 'Login terakhir'])
        ->assertSee(['Budi Gudang', 'budi', 'User', 'AA', 'Aktif', 'Belum pernah']);
});

it('menambah user dengan password sementara yang wajib diganti', function () {
    $warehouse = Warehouse::create(['code' => 'AA', 'name' => 'Gudang AA']);
    actingAs(administrator());

    $component = Livewire::test(Users::class)
        ->call('create')
        ->set('name', 'Budi Gudang')
        ->set('username', ' Budi.Gudang ')
        ->set('email', '')
        ->set('role', 'super_user')
        ->set('warehouse_id', $warehouse->id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false);

    $temporary = $component->get('tempPassword');
    expect($temporary)->toBeString()->toHaveLength(12)->toMatch('/[A-Za-z]/')->toMatch('/[0-9]/');

    $user = User::where('username', 'budi.gudang')->first();
    expect($user)->not->toBeNull()
        ->and($user->email)->toBeNull()
        ->and($user->warehouse_id)->toBe($warehouse->id)
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and($user->role())->toBe(Role::SuperUser)
        ->and(Hash::check($temporary, $user->password))->toBeTrue();

    $component->call('dismissTempPassword')->assertSet('tempPassword', null);
});

it('memvalidasi form user', function () {
    userWithRole(Role::User, ['username' => 'budi', 'email' => 'budi@logamjawa.com']);
    actingAs(administrator());

    Livewire::test(Users::class)
        ->call('create')
        ->call('save')
        ->assertHasErrors(['name' => 'required', 'username' => 'required']);

    Livewire::test(Users::class)
        ->call('create')
        ->set('name', 'Budi 2')
        ->set('username', 'budi')
        ->set('email', 'budi@logamjawa.com')
        ->call('save')
        ->assertHasErrors(['username' => 'unique', 'email' => 'unique']);

    Livewire::test(Users::class)
        ->call('create')
        ->set('name', 'Budi 2')
        ->set('username', 'budi baru!')
        ->call('save')
        ->assertHasErrors(['username' => 'regex']);

    Livewire::test(Users::class)
        ->call('create')
        ->set('name', 'Budi 2')
        ->set('username', 'budi2')
        ->set('role', 'pemilik')
        ->call('save')
        ->assertHasErrors(['role']);
});

it('mengubah data user dan levelnya', function () {
    $user = userWithRole(Role::User, ['username' => 'budi']);
    actingAs(administrator());

    Livewire::test(Users::class)
        ->call('edit', $user->id)
        ->assertSet('username', 'budi')
        ->set('name', 'Budi Santoso')
        ->set('role', 'super_user')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('Budi Santoso')
        ->and($user->fresh()->role())->toBe(Role::SuperUser);
});

it('mereset password: password sementara baru dan wajib ganti', function () {
    $user = userWithRole(Role::User, ['password' => 'lama-lama-123', 'must_change_password' => false]);
    actingAs(administrator());

    $component = Livewire::test(Users::class)->call('resetPassword', $user->id);

    $temporary = $component->get('tempPassword');
    $user->refresh();

    expect($temporary)->toBeString()
        ->and(Hash::check($temporary, $user->password))->toBeTrue()
        ->and(Hash::check('lama-lama-123', $user->password))->toBeFalse()
        ->and($user->must_change_password)->toBeTrue();
});

it('menonaktifkan dan mengaktifkan user tanpa menghapusnya', function () {
    $user = userWithRole(Role::User);
    actingAs(administrator());

    Livewire::test(Users::class)
        ->call('deactivate', $user->id);

    expect($user->fresh()->is_active)->toBeFalse();

    Livewire::test(Users::class)->call('activate', $user->id);

    expect($user->fresh()->is_active)->toBeTrue();
    expect(User::whereKey($user->id)->exists())->toBeTrue();
});

it('administrator tidak bisa menonaktifkan dirinya sendiri', function () {
    $admin = administrator();
    actingAs($admin);

    Livewire::test(Users::class)
        ->call('deactivate', $admin->id)
        ->assertDispatched('toast', message: 'Anda tidak bisa menonaktifkan akun sendiri.', kind: 'error');

    expect($admin->fresh()->is_active)->toBeTrue();
});

it('administrator tidak bisa menurunkan level akunnya sendiri', function () {
    $admin = administrator();
    actingAs($admin);

    Livewire::test(Users::class)
        ->call('edit', $admin->id)
        ->set('role', 'user')
        ->call('save')
        ->assertHasErrors(['role']);

    expect($admin->fresh()->isAdministrator())->toBeTrue();
});

it('administrator bisa mengubah nama dan gudang akunnya sendiri', function () {
    $admin = administrator();
    actingAs($admin);

    Livewire::test(Users::class)
        ->call('edit', $admin->id)
        ->set('name', 'Nama Baru')
        ->call('save')
        ->assertHasNoErrors();

    expect($admin->fresh()->name)->toBe('Nama Baru')
        ->and($admin->fresh()->isAdministrator())->toBeTrue();
});

it('tidak menyediakan hapus user', function () {
    expect(method_exists(Users::class, 'delete'))->toBeFalse();
});

it('menolak aksi Livewire dari user tanpa izin user.manage', function (Role $role) {
    $target = userWithRole(Role::User);
    actingAs(userWithRole($role));

    Livewire::test(Users::class)->assertForbidden();
})->with([Role::User, Role::SuperUser]);
