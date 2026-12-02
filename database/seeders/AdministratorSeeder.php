<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdministratorSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('username', 'setyo')->exists()) {
            return;
        }

        $password = config('erp.admin_initial_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('ADMIN_INITIAL_PASSWORD belum diisi di .env.');
        }

        $user = User::create([
            'name' => 'Setyo Nugroho',
            'username' => 'setyo',
            'email' => 'setyonugroho@logamjawa.com',
            'password' => $password,
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $user->assignRole(Role::Administrator->value);
    }
}
