<?php

use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AdministratorSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

it('membuat gudang, role, dan satu administrator awal', function () {
    config(['erp.admin_initial_password' => 'password-awal-uji-123']);

    $this->seed(DatabaseSeeder::class);

    expect(Warehouse::pluck('code')->sort()->values()->all())->toBe(['A3', 'A3-MKD', 'AA', 'BLG']);

    $admin = User::where('username', 'setyo')->first();
    expect($admin)->not->toBeNull()
        ->and($admin->name)->toBe('Setyo Nugroho')
        ->and($admin->email)->toBe('setyonugroho@logamjawa.com')
        ->and($admin->isAdministrator())->toBeTrue()
        ->and($admin->must_change_password)->toBeTrue()
        ->and($admin->is_active)->toBeTrue()
        ->and(Hash::check('password-awal-uji-123', $admin->password))->toBeTrue();
});

it('aman dijalankan berulang dan tidak menimpa password administrator', function () {
    config(['erp.admin_initial_password' => 'password-awal-uji-123']);
    $this->seed(DatabaseSeeder::class);

    User::where('username', 'setyo')->first()->update(['password' => 'sudah-diganti-456']);

    $this->seed(DatabaseSeeder::class);

    expect(User::where('username', 'setyo')->count())->toBe(1)
        ->and(Hash::check('sudah-diganti-456', User::where('username', 'setyo')->first()->password))->toBeTrue()
        ->and(Warehouse::count())->toBe(4);
});

it('gagal bila ADMIN_INITIAL_PASSWORD kosong', function () {
    config(['erp.admin_initial_password' => '']);

    expect(fn () => $this->seed(AdministratorSeeder::class))
        ->toThrow(RuntimeException::class, 'ADMIN_INITIAL_PASSWORD');
});

it('tidak menulis password awal di kode atau repositori', function () {
    foreach (['database/seeders', 'config/erp.php', '.env.example'] as $relative) {
        $files = is_dir(base_path($relative))
            ? glob(base_path($relative).'/*.php')
            : [base_path($relative)];

        foreach ($files as $file) {
            expect(file_get_contents($file))->not->toMatch('/ADMIN_INITIAL_PASSWORD[ \t]*=[ \t]*\S+/');
        }
    }
});
