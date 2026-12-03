<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Pembuatan akun user, dipakai halaman Kelola user dan tool MCP create_user supaya aturannya satu.
 */
class UserAccounts
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'username' => [
                'required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9._-]+$/',
                Rule::unique('users', 'username')->ignore($ignoreId),
            ],
            'email' => ['nullable', 'email', 'max:160', Rule::unique('users', 'email')->ignore($ignoreId)],
            'role' => ['required', Rule::enum(Role::class)],
            'warehouse_id' => ['nullable', Rule::exists('md_warehouses', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf kecil, angka, titik, garis bawah, dan strip.',
        ];
    }

    /**
     * Membuat user aktif dengan password sementara dan wajib ganti password saat login pertama.
     *
     * @param  array{name: string, username: string, email: ?string, role: string, warehouse_id: ?int}  $data
     * @return array{user: User, password: string}
     */
    public function create(array $data, string $via = 'web'): array
    {
        $password = $this->makeTemporaryPassword();

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'warehouse_id' => $data['warehouse_id'],
            'password' => $password,
            'is_active' => true,
            'must_change_password' => true,
        ]);
        $user->assignRole($data['role']);

        AuditLog::record('create', $user, null, [
            'username' => $user->username,
            'name' => $user->name,
            'role' => $data['role'],
            'warehouse_id' => $user->warehouse_id,
            'via' => $via,
        ]);

        return ['user' => $user, 'password' => $password];
    }

    public function makeTemporaryPassword(): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ';
        $numbers = '23456789';
        $pool = $letters.$numbers;
        $length = 12;

        // Selalu mengandung huruf dan angka, sesuai aturan password.
        $chars = [$letters[random_int(0, strlen($letters) - 1)], $numbers[random_int(0, strlen($numbers) - 1)]];

        while (count($chars) < $length) {
            $chars[] = $pool[random_int(0, strlen($pool) - 1)];
        }

        shuffle($chars);

        return implode('', $chars);
    }
}
