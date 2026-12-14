<?php

use App\Enums\Role;
use App\Livewire\Admin\Users;
use App\Livewire\Auth\ChangePassword;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Impersonation;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

it('administrator bisa masuk sebagai user dan pindah akun', function () {
    $admin = administrator();
    $target = userWithRole(Role::User, ['name' => 'Budi Gudang']);
    actingAs($admin);

    Livewire::test(Users::class)
        ->call('impersonate', $target->id)
        ->assertRedirect(route('dashboard'));

    expect(auth()->id())->toBe($target->id)
        ->and(session(Impersonation::SESSION_KEY))->toBe($admin->id);
});

it('menampilkan pita peringatan dengan tombol kembali selama menyamar', function () {
    $admin = administrator(['name' => 'Ani Admin']);
    $target = userWithRole(Role::User, ['name' => 'Budi Gudang']);
    actingAs($target)->withSession([Impersonation::SESSION_KEY => $admin->id]);

    get('/dashboard')
        ->assertOk()
        ->assertSee('Anda sedang masuk sebagai Budi Gudang')
        ->assertSee('administrator: Ani Admin')
        ->assertSee('Kembali ke akun saya');
});

it('tidak menampilkan pita peringatan pada sesi biasa', function () {
    actingAs(userWithRole(Role::User));

    get('/dashboard')->assertOk()->assertDontSee('Anda sedang masuk sebagai');
});

it('kembali ke akun administrator dan mencatatnya', function () {
    $admin = administrator();
    $target = userWithRole(Role::User);
    actingAs($target)->withSession([Impersonation::SESSION_KEY => $admin->id]);

    post(route('impersonate.stop'))->assertRedirect(route('admin.users'));

    expect(auth()->id())->toBe($admin->id)
        ->and(session()->has(Impersonation::SESSION_KEY))->toBeFalse();

    $log = AuditLog::where('action', 'impersonate_stop')->sole();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->record_id)->toBe($target->id);
});

it('menolak tombol kembali bila tidak sedang menyamar', function () {
    actingAs(administrator());

    post(route('impersonate.stop'))->assertForbidden();
});

it('mencatat awal sesi dan menandai administrator pada catatan audit berikutnya', function () {
    $admin = administrator(['name' => 'Ani Admin']);
    $target = userWithRole(Role::User);
    actingAs($admin);

    Livewire::test(Users::class)->call('impersonate', $target->id);

    $start = AuditLog::where('action', 'impersonate_start')->sole();
    expect($start->user_id)->toBe($admin->id)
        ->and($start->impersonator_id)->toBeNull()
        ->and($start->record_id)->toBe($target->id);

    $record = AuditLog::record('update', $target, ['name' => 'a'], ['name' => 'b']);

    expect($record->user_id)->toBe($target->id)
        ->and($record->impersonator_id)->toBe($admin->id)
        ->and($record->impersonator->name)->toBe('Ani Admin');
});

it('tidak menandai administrator pada catatan audit biasa', function () {
    $user = userWithRole(Role::User);
    actingAs($user);

    expect(AuditLog::record('update', $user)->impersonator_id)->toBeNull();
});

it('hanya administrator yang boleh, super user dan user tidak', function () {
    $target = userWithRole(Role::User);

    actingAs(userWithRole(Role::SuperUser));
    Livewire::test(Users::class)
        ->call('impersonate', $target->id)
        ->assertDispatched('toast');

    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse();

    actingAs(userWithRole(Role::User));
    Livewire::test(Users::class)->assertForbidden();
});

it('menolak masuk sebagai diri sendiri, administrator lain, dan akun nonaktif', function () {
    $admin = administrator();
    $otherAdmin = administrator();
    $inactive = userWithRole(Role::User, ['is_active' => false]);
    actingAs($admin);

    foreach ([$admin, $otherAdmin, $inactive] as $target) {
        Livewire::test(Users::class)
            ->call('impersonate', $target->id)
            ->assertDispatched('toast');

        expect(auth()->id())->toBe($admin->id);
    }

    expect(AuditLog::where('action', 'impersonate_start')->count())->toBe(0);
});

it('menolak menyamar bertingkat', function () {
    $admin = administrator();
    $superUser = userWithRole(Role::SuperUser);
    $target = userWithRole(Role::User);
    actingAs($superUser)->withSession([Impersonation::SESSION_KEY => $admin->id]);

    Livewire::test(Users::class)->call('impersonate', $target->id)->assertDispatched('toast');

    expect(auth()->id())->toBe($superUser->id);
});

it('menampilkan tombol Masuk sebagai hanya untuk administrator', function () {
    userWithRole(Role::User, ['name' => 'Budi Gudang']);

    actingAs(administrator());
    Livewire::test(Users::class)->assertSee('Masuk sebagai Budi Gudang');

    actingAs(userWithRole(Role::SuperUser));
    Livewire::test(Users::class)->assertDontSee('Masuk sebagai Budi Gudang');
});

it('tidak memaksa ganti password user saat administrator menyamar, dan tidak mengizinkan menggantinya', function () {
    $admin = administrator();
    $target = userWithRole(Role::User, ['must_change_password' => true]);
    actingAs($target)->withSession([Impersonation::SESSION_KEY => $admin->id]);

    get('/dashboard')->assertOk()->assertSee('Dashboard');
    get('/password/change')->assertForbidden();
    Livewire::test(ChangePassword::class)->assertForbidden();

    expect($target->fresh()->must_change_password)->toBeTrue();
});

it('mengakhiri sesi bila administrator asli dinonaktifkan', function () {
    $admin = administrator();
    $target = userWithRole(Role::User);
    actingAs($target)->withSession([Impersonation::SESSION_KEY => $admin->id]);
    $admin->forceFill(['is_active' => false])->save();

    get('/dashboard')->assertRedirect(route('login'));

    $this->assertGuest();
});

it('keluar dari sesi sepenuhnya bila administrator tidak berhak saat kembali', function () {
    $admin = administrator();
    $target = userWithRole(Role::User);
    $admin->forceFill(['is_active' => false])->save();
    actingAs($target)->withSession([Impersonation::SESSION_KEY => $admin->id]);

    post(route('impersonate.stop'))->assertRedirect(route('login'));

    $this->assertGuest();
});

it('menampilkan nama administrator pada log audit', function () {
    $admin = administrator(['name' => 'Ani Admin']);
    $target = userWithRole(Role::User, ['name' => 'Budi Gudang']);
    actingAs($target)->withSession([Impersonation::SESSION_KEY => $admin->id]);
    AuditLog::record('update', $target, ['name' => 'a'], ['name' => 'b']);

    actingAs($admin);
    get('/admin/audit')
        ->assertOk()
        ->assertSee('oleh administrator Ani Admin');
});

it('mengizinkan administrator memasuki super user, tetapi tidak sebaliknya', function () {
    expect(app(Impersonation::class)->canImpersonate(administrator(), userWithRole(Role::SuperUser)))->toBeTrue()
        ->and(app(Impersonation::class)->canImpersonate(userWithRole(Role::SuperUser), User::factory()->create()))->toBeFalse();
});
