<?php

use App\Enums\LoginStatus;
use App\Enums\Role;
use App\Livewire\Auth\Login;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

function attemptLogin(string $username, string $password, bool $remember = false)
{
    return Livewire::test(Login::class)
        ->set('username', $username)
        ->set('password', $password)
        ->set('remember', $remember)
        ->call('login');
}

it('tidak bisa membuka dashboard tanpa login', function () {
    get('/dashboard')->assertRedirect('/login');
});

it('mengarahkan / ke login atau dashboard', function () {
    get('/')->assertRedirect('/login');

    actingAs(userWithRole(Role::User));
    get('/')->assertRedirect('/dashboard');
});

it('menampilkan form login dengan teks yang ditentukan', function () {
    get('/login')
        ->assertOk()
        ->assertSee('Masuk ke ERP Logam Jawa')
        ->assertSee('Ingat saya selama 30 hari')
        ->assertSee('Lupa password? Hubungi administrator.');
});

it('mengalihkan user yang sudah login dari /login ke dashboard', function () {
    actingAs(userWithRole(Role::User));

    get('/login')->assertRedirect('/dashboard');
});

it('login dengan username dan password berhasil', function () {
    $user = userWithRole(Role::User, ['username' => 'budi', 'password' => 'rahasia12345']);

    attemptLogin('budi', 'rahasia12345')->assertRedirect('/dashboard');

    expect(Auth::id())->toBe($user->id);
    expect($user->fresh()->last_login_at)->not->toBeNull();
    expect($user->fresh()->last_login_ip)->not->toBeNull();

    $log = LoginLog::latest('id')->first();
    expect($log->status)->toBe(LoginStatus::Success)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->username_input)->toBe('budi');
});

it('tidak membedakan huruf besar dan kecil pada username', function () {
    userWithRole(Role::User, ['username' => 'budi', 'password' => 'rahasia12345']);

    attemptLogin('  BUDI ', 'rahasia12345')->assertRedirect('/dashboard');
});

it('menolak login salah tanpa membocorkan mana yang salah', function () {
    userWithRole(Role::User, ['username' => 'budi', 'password' => 'rahasia12345']);

    $wrongPassword = attemptLogin('budi', 'salah-salah-1');
    $unknownUser = attemptLogin('tidak-ada', 'rahasia12345');

    $wrongPassword->assertSet('error', 'Username atau password tidak cocok.');
    $unknownUser->assertSet('error', 'Username atau password tidak cocok.');

    expect(Auth::check())->toBeFalse();
    expect(LoginLog::where('status', LoginStatus::Failed)->count())->toBe(2);
    expect(LoginLog::where('username_input', 'tidak-ada')->first()->user_id)->toBeNull();
});

it('menolak percobaan ke-6 dalam 1 menit walau password benar', function () {
    userWithRole(Role::User, ['username' => 'budi', 'password' => 'rahasia12345']);

    foreach (range(1, 5) as $i) {
        attemptLogin('budi', 'salah-salah-1')->assertSet('error', 'Username atau password tidak cocok.');
    }

    $sixth = attemptLogin('budi', 'rahasia12345');

    expect($sixth->get('error'))->toStartWith('Terlalu banyak percobaan. Coba lagi dalam ')
        ->toEndWith(' detik.');
    expect(Auth::check())->toBeFalse();
    expect(LoginLog::where('status', LoginStatus::Locked)->count())->toBe(1);
});

it('kunci login berlaku per kombinasi username dan IP', function () {
    userWithRole(Role::User, ['username' => 'budi', 'password' => 'rahasia12345']);
    userWithRole(Role::User, ['username' => 'sari', 'password' => 'rahasia12345']);

    foreach (range(1, 5) as $i) {
        attemptLogin('budi', 'salah-salah-1');
    }

    attemptLogin('sari', 'rahasia12345')->assertRedirect('/dashboard');
});

it('menolak akun nonaktif setelah password benar dan mencatat inactive', function () {
    userWithRole(Role::User, ['username' => 'budi', 'password' => 'rahasia12345', 'is_active' => false]);

    attemptLogin('budi', 'rahasia12345')
        ->assertSet('error', 'Akun ini dinonaktifkan. Hubungi administrator.');

    expect(Auth::check())->toBeFalse();
    expect(LoginLog::where('status', LoginStatus::Inactive)->count())->toBe(1);
});

it('tidak membocorkan status nonaktif bila password salah', function () {
    userWithRole(Role::User, ['username' => 'budi', 'password' => 'rahasia12345', 'is_active' => false]);

    attemptLogin('budi', 'salah-salah-1')->assertSet('error', 'Username atau password tidak cocok.');
});

it('mewajibkan ganti password pada login pertama', function () {
    userWithRole(Role::User, ['username' => 'baru', 'password' => 'sementara123', 'must_change_password' => true]);

    attemptLogin('baru', 'sementara123')->assertRedirect(route('password.change'));

    expect(LoginLog::where('status', LoginStatus::Success)->count())->toBe(1);
});

it('mewajibkan username dan password', function () {
    Livewire::test(Login::class)
        ->call('login')
        ->assertHasErrors(['username' => 'required', 'password' => 'required']);
});

it('mengeluarkan user yang dinonaktifkan saat sedang login pada request berikutnya', function () {
    $user = userWithRole(Role::User);

    actingAs($user);
    get('/dashboard')->assertOk();

    $user->update(['is_active' => false]);

    get('/dashboard')
        ->assertRedirect('/login')
        ->assertSessionHas('login_error', 'Akun ini dinonaktifkan. Hubungi administrator.');

    expect(Auth::check())->toBeFalse();
    expect(LoginLog::where('status', LoginStatus::Inactive)->where('user_id', $user->id)->exists())->toBeTrue();
});

it('mencatat logout dan mengakhiri sesi', function () {
    $user = userWithRole(Role::User);

    actingAs($user);
    post('/logout')->assertRedirect('/login');

    expect(Auth::check())->toBeFalse();
    expect(LoginLog::where('status', LoginStatus::Logout)->where('user_id', $user->id)->exists())->toBeTrue();
});

it('tidak menerima logout dari tamu', function () {
    post('/logout')->assertRedirect('/login');
});

it('memakai masa berlaku ingat saya 30 hari', function () {
    $duration = (fn () => $this->rememberDuration)->call(Auth::guard('web'));

    expect($duration)->toBe(60 * 24 * 30);
});

it('menutup sesi tanpa ingat saya setelah 8 jam tidak aktif', function () {
    expect(config('session.lifetime'))->toBe(480);
});

it('tidak menyimpan user tanpa username di basis data', function () {
    expect(fn () => User::forceCreate(['name' => 'X', 'password' => 'x', 'email' => 'x@x.id']))
        ->toThrow(QueryException::class);
});

it('menyediakan tombol pasang aplikasi dan tautan manifest PWA di halaman login', function () {
    get('/login')
        ->assertOk()
        ->assertSee('Pasang aplikasi')
        ->assertSee('manifest.webmanifest', false);
});

it('memiliki manifest PWA dengan ikon dan service worker yang valid', function () {
    $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['display'])->toBe('standalone')
        ->and($manifest['start_url'])->toBe('/');

    foreach ($manifest['icons'] as $icon) {
        expect(public_path(ltrim($icon['src'], '/')))->toBeFile();
    }

    expect(public_path('sw.js'))->toBeFile();
});
