<?php

use App\Enums\Role;
use App\Livewire\Admin\Users;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('administrator dan super user bisa membuka Kelola user, user biasa tidak', function () {
    get('/admin/users')->assertRedirect('/login');

    actingAs(userWithRole(Role::User));
    get('/admin/users')->assertForbidden();

    actingAs(userWithRole(Role::SuperUser));
    get('/admin/users')->assertOk()->assertSee('Kelola user');

    actingAs(administrator());
    get('/admin/users')->assertOk()->assertSee('Kelola user');
});

it('menu Kelola user terlihat oleh super user dan administrator, tidak oleh user biasa', function () {
    actingAs(userWithRole(Role::User));
    get('/dashboard')->assertOk()->assertDontSee('Kelola user');

    actingAs(userWithRole(Role::SuperUser));
    get('/dashboard')->assertOk()->assertSee('Kelola user');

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

it('menolak aksi Livewire dari user tanpa izin user.manage', function () {
    actingAs(userWithRole(Role::User));

    Livewire::test(Users::class)->assertForbidden();
});

describe('super user', function () {
    it('bisa menambah user level user, tapi tidak level lain', function () {
        actingAs(userWithRole(Role::SuperUser));

        Livewire::test(Users::class)
            ->call('create')
            ->set('name', 'Staf Baru')
            ->set('username', 'staf.baru')
            ->set('role', 'user')
            ->call('save')
            ->assertHasNoErrors();

        expect(User::where('username', 'staf.baru')->first()->role())->toBe(Role::User);

        foreach (['super_user', 'administrator'] as $role) {
            Livewire::test(Users::class)
                ->call('create')
                ->set('name', 'Coba Naik')
                ->set('username', "coba.{$role}")
                ->set('role', $role)
                ->call('save')
                ->assertHasErrors(['role']);

            expect(User::where('username', "coba.{$role}")->exists())->toBeFalse();
        }
    });

    it('bisa mengubah, mereset password, menonaktifkan, dan mengaktifkan user level user', function () {
        $target = userWithRole(Role::User, ['name' => 'Budi', 'password' => 'lama-lama-123', 'must_change_password' => false]);
        actingAs(userWithRole(Role::SuperUser));

        Livewire::test(Users::class)
            ->call('edit', $target->id)
            ->set('name', 'Budi Santoso')
            ->call('save')
            ->assertHasNoErrors();

        $component = Livewire::test(Users::class)->call('resetPassword', $target->id);

        Livewire::test(Users::class)->call('deactivate', $target->id);
        expect($target->fresh()->is_active)->toBeFalse();

        Livewire::test(Users::class)->call('activate', $target->id);

        expect($target->fresh()->name)->toBe('Budi Santoso')
            ->and($target->fresh()->is_active)->toBeTrue()
            ->and(Hash::check($component->get('tempPassword'), $target->fresh()->password))->toBeTrue();
    });

    it('tidak bisa menaikkan level user', function (string $role) {
        $target = userWithRole(Role::User);
        actingAs(userWithRole(Role::SuperUser));

        Livewire::test(Users::class)
            ->call('edit', $target->id)
            ->set('role', $role)
            ->call('save')
            ->assertHasErrors(['role']);

        expect($target->fresh()->role())->toBe(Role::User);
    })->with(['super_user', 'administrator']);

    it('tidak bisa mengubah super user lain atau administrator', function (Role $targetRole) {
        $target = userWithRole($targetRole, ['name' => 'Asli', 'password' => 'lama-lama-123']);
        actingAs(userWithRole(Role::SuperUser));

        $component = Livewire::test(Users::class)
            ->call('edit', $target->id)
            ->assertSet('showForm', false)
            ->assertSet('editingId', null)
            ->assertDispatched('toast', message: 'Anda tidak berwenang mengubah akun ini.', kind: 'error');

        // Menyetel editingId langsung dari browser pun ditolak saat menyimpan.
        $component->set('editingId', $target->id)
            ->set('name', 'Diubah')
            ->set('username', $target->username)
            ->set('role', $targetRole->value)
            ->call('save')
            ->assertDispatched('toast', message: 'Anda tidak berwenang mengubah akun ini.', kind: 'error');

        Livewire::test(Users::class)->call('resetPassword', $target->id)->assertSet('tempPassword', null);
        Livewire::test(Users::class)->call('deactivate', $target->id);

        $target->forceFill(['is_active' => false])->save();
        Livewire::test(Users::class)->call('activate', $target->id);

        $target->refresh();

        expect($target->name)->toBe('Asli')
            ->and($target->role())->toBe($targetRole)
            ->and(Hash::check('lama-lama-123', $target->password))->toBeTrue()
            ->and($target->is_active)->toBeFalse();
    })->with([Role::SuperUser, Role::Administrator]);

    it('tidak menampilkan tombol aksi untuk super user lain dan administrator', function () {
        userWithRole(Role::SuperUser, ['name' => 'Kepala Dua']);
        administrator(['name' => 'Pemilik Sistem']);
        userWithRole(Role::User, ['name' => 'Staf Biasa']);
        actingAs(userWithRole(Role::SuperUser));

        Livewire::test(Users::class)
            ->assertSee('Edit Staf Biasa')
            ->assertSee('Reset password Staf Biasa')
            ->assertDontSee('Edit Kepala Dua')
            ->assertDontSee('Reset password Kepala Dua')
            ->assertDontSee('Edit Pemilik Sistem')
            ->assertDontSee('Nonaktifkan Pemilik Sistem');
    });

    it('bisa mengubah nama akun sendiri, tapi tidak level dan gudangnya', function () {
        $warehouse = Warehouse::create(['code' => 'AA', 'name' => 'Gudang AA']);
        $other = Warehouse::create(['code' => 'BB', 'name' => 'Gudang BB']);
        $self = userWithRole(Role::SuperUser, ['warehouse_id' => $warehouse->id]);
        actingAs($self);

        Livewire::test(Users::class)
            ->call('edit', $self->id)
            ->set('name', 'Nama Baru')
            ->set('warehouse_id', $other->id)
            ->call('save')
            ->assertHasNoErrors();

        expect($self->fresh()->name)->toBe('Nama Baru')
            ->and($self->fresh()->warehouse_id)->toBe($warehouse->id)
            ->and($self->fresh()->role())->toBe(Role::SuperUser);

        Livewire::test(Users::class)
            ->call('edit', $self->id)
            ->set('role', 'administrator')
            ->call('save')
            ->assertHasErrors(['role']);

        expect($self->fresh()->role())->toBe(Role::SuperUser);
    });

    it('tidak bisa mereset password atau menonaktifkan akun sendiri', function () {
        $self = userWithRole(Role::SuperUser);
        actingAs($self);

        Livewire::test(Users::class)
            ->call('resetPassword', $self->id)
            ->assertSet('tempPassword', null)
            ->call('deactivate', $self->id)
            ->assertDispatched('toast', message: 'Anda tidak bisa menonaktifkan akun sendiri.', kind: 'error');

        expect($self->fresh()->is_active)->toBeTrue();
    });
});
