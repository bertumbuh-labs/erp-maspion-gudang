<?php

use App\Enums\Role;
use App\Livewire\Auth\ChangePassword;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('mengarahkan user yang wajib ganti password ke /password/change dari halaman lain', function () {
    actingAs(userWithRole(Role::User, ['must_change_password' => true]));

    get('/dashboard')->assertRedirect(route('password.change'));
    get('/admin/users')->assertRedirect(route('password.change'));
});

it('boleh membuka halaman ganti password walau wajib ganti', function () {
    actingAs(userWithRole(Role::User, ['must_change_password' => true]));

    get('/password/change')
        ->assertOk()
        ->assertSee('Anda harus mengganti password sebelum memakai aplikasi.');
});

it('tamu diarahkan ke login', function () {
    get('/password/change')->assertRedirect('/login');
});

it('menyimpan password baru dan menghapus tanda wajib ganti', function () {
    $user = userWithRole(Role::User, ['password' => 'sementara123', 'must_change_password' => true]);
    actingAs($user);

    Livewire::test(ChangePassword::class)
        ->set('current_password', 'sementara123')
        ->set('new_password', 'passwordbaru99')
        ->set('new_password_confirmation', 'passwordbaru99')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    $user->refresh();
    expect(Hash::check('passwordbaru99', $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeFalse();

    get('/dashboard')->assertOk();
});

it('menolak password saat ini yang salah', function () {
    actingAs(userWithRole(Role::User, ['password' => 'sementara123']));

    Livewire::test(ChangePassword::class)
        ->set('current_password', 'bukan-itu-123')
        ->set('new_password', 'passwordbaru99')
        ->set('new_password_confirmation', 'passwordbaru99')
        ->call('save')
        ->assertHasErrors(['current_password']);
});

it('menolak password baru yang tidak memenuhi aturan', function (string $password, string $message) {
    actingAs(userWithRole(Role::User, ['password' => 'sementara123']));

    Livewire::test(ChangePassword::class)
        ->set('current_password', 'sementara123')
        ->set('new_password', $password)
        ->set('new_password_confirmation', $password)
        ->call('save')
        ->assertHasErrors(['new_password'])
        ->assertSee($message);
})->with([
    'terlalu pendek' => ['abc123', 'minimal 10 karakter'],
    'tanpa angka' => ['hurufsajaya', 'harus mengandung angka'],
    'tanpa huruf' => ['1234567890', 'harus mengandung huruf'],
]);

it('menolak konfirmasi yang tidak sama', function () {
    actingAs(userWithRole(Role::User, ['password' => 'sementara123']));

    Livewire::test(ChangePassword::class)
        ->set('current_password', 'sementara123')
        ->set('new_password', 'passwordbaru99')
        ->set('new_password_confirmation', 'passwordlain99')
        ->call('save')
        ->assertHasErrors(['new_password']);
});

it('menolak password baru yang sama dengan password lama', function () {
    actingAs(userWithRole(Role::User, ['password' => 'sementara123']));

    Livewire::test(ChangePassword::class)
        ->set('current_password', 'sementara123')
        ->set('new_password', 'sementara123')
        ->set('new_password_confirmation', 'sementara123')
        ->call('save')
        ->assertHasErrors(['new_password']);
});
