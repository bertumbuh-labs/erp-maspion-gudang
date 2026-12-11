<?php

namespace App\Mcp\Tools\Tulis;

use App\Enums\Role;
use App\Models\Warehouse;
use App\Services\UserAccounts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('create_user')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
#[IsIdempotent(false)]
#[Description('Membuat akun user ERP baru. Hanya untuk administrator, dan hanya role user atau super_user. Hasilnya password sementara yang tampil sekali: sampaikan langsung ke yang bersangkutan, yang wajib menggantinya saat login pertama. Pastikan nama, username, dan role sudah jelas dari pengguna sebelum memanggil.')]
class BuatUserTool extends Tool
{
    /** Role yang boleh dibuat lewat Claude. Administrator hanya dibuat dari halaman Kelola user. */
    public const ALLOWED_ROLES = [Role::User, Role::SuperUser];

    private const MAX_PER_HOUR = 10;

    /**
     * Tool disembunyikan dari pengguna selain administrator; handle() tetap memeriksa ulang.
     * Sengaja memeriksa level administrator, bukan user.manage, karena super user juga memegang
     * user.manage (terbatas pada akun level user di halaman Kelola user).
     */
    public function shouldRegister(): bool
    {
        return auth()->user()?->isAdministrator() === true;
    }

    public function handle(Request $request, UserAccounts $accounts): Response|ResponseFactory
    {
        $actor = $request->user();

        if ($actor?->isAdministrator() !== true) {
            return Response::error('create_user hanya untuk administrator.');
        }

        $data = $this->validated($request);

        $limitKey = 'mcp-create-user:'.$actor->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_PER_HOUR)) {
            return Response::error('Batas '.self::MAX_PER_HOUR.' akun per jam lewat Claude sudah tercapai. Coba lagi nanti atau buat dari halaman Kelola user.');
        }

        RateLimiter::hit($limitKey, 3600);

        ['user' => $user, 'password' => $password] = $accounts->create($data, 'mcp');

        $roleLabel = Role::from($data['role'])->label();
        $warehouse = $user->warehouse?->code;

        return Response::structured([
            'summary' => "User {$user->username} ({$user->name}) dibuat sebagai {$roleLabel}.",
            'username' => $user->username,
            'name' => $user->name,
            'role' => $data['role'],
            'email' => $user->email,
            'warehouse' => $warehouse,
            'temporary_password' => $password,
            'must_change_password' => true,
            'note' => 'Password sementara hanya tampil sekali ini dan tidak bisa dilihat lagi. Sampaikan langsung ke yang bersangkutan; ia wajib menggantinya saat login pertama. Jika hilang, reset password dari halaman Kelola user.',
        ]);
    }

    /**
     * @return array{name: string, username: string, email: ?string, role: string, warehouse_id: ?int}
     */
    private function validated(Request $request): array
    {
        $allowed = array_map(fn (Role $role): string => $role->value, self::ALLOWED_ROLES);
        $rules = UserAccounts::rules();

        $input = [
            'name' => trim((string) $request->get('name')),
            'username' => Str::lower(trim((string) $request->get('username'))),
            'email' => filled($request->get('email')) ? trim((string) $request->get('email')) : null,
            'role' => $request->get('role') ?: Role::User->value,
            'warehouse' => filled($request->get('warehouse')) ? trim((string) $request->get('warehouse')) : null,
        ];

        $validated = Validator::make($input, [
            'name' => $rules['name'],
            'username' => $rules['username'],
            'email' => $rules['email'],
            'role' => ['required', Rule::in($allowed)],
            'warehouse' => ['nullable', Rule::exists('md_warehouses', 'code')->where('is_active', true)],
        ], [
            ...UserAccounts::messages(),
            'name.required' => 'Nama wajib diisi.',
            'username.required' => 'Username wajib diisi.',
            'username.min' => 'Username minimal 3 karakter.',
            'email.email' => 'Format email tidak valid.',
            'role.in' => "Role ':input' tidak bisa dibuat lewat Claude. Pilihan: ".implode(', ', $allowed).'. Administrator dibuat dari halaman Kelola user.',
            'warehouse.exists' => "Gudang ':input' tidak ada.",
            'username.unique' => "Username ':input' sudah dipakai.",
            'email.unique' => "Email ':input' sudah dipakai.",
        ])->validate();

        return [
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'] ?? null,
            'role' => $validated['role'],
            'warehouse_id' => isset($validated['warehouse']) ? Warehouse::where('code', $validated['warehouse'])->value('id') : null,
        ];
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nama lengkap, maksimal 120 karakter.')->required(),
            'username' => $schema->string()->description('Username login: huruf kecil, angka, titik, garis bawah, atau strip; 3 sampai 40 karakter.')->required(),
            'role' => $schema->string()->enum(array_map(fn (Role $role): string => $role->value, self::ALLOWED_ROLES))->description('user (default) atau super_user.'),
            'email' => $schema->string()->description('Email, opsional.'),
            'warehouse' => $schema->string()->description('Kode gudang tempat user bekerja (AA, A3, A3-MKD, BLG), opsional.'),
        ];
    }
}
