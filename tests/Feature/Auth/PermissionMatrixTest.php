<?php

use App\Enums\Role;
use Spatie\Permission\Models\Role as RoleModel;

$matrix = [
    'dashboard.view' => ['user' => true, 'super_user' => true, 'administrator' => true],
    'master.view' => ['user' => true, 'super_user' => true, 'administrator' => true],
    'master.create' => ['user' => true, 'super_user' => true, 'administrator' => true],
    'master.update' => ['user' => true, 'super_user' => true, 'administrator' => true],
    'master.delete' => ['user' => false, 'super_user' => true, 'administrator' => true],
    'trx.view' => ['user' => true, 'super_user' => true, 'administrator' => true],
    'trx.create' => ['user' => true, 'super_user' => true, 'administrator' => true],
    'trx.update' => ['user' => true, 'super_user' => true, 'administrator' => true],
    'trx.post' => ['user' => true, 'super_user' => true, 'administrator' => true],
    'trx.void' => ['user' => false, 'super_user' => true, 'administrator' => true],
    'period.close' => ['user' => false, 'super_user' => true, 'administrator' => true],
    'adjustment.post' => ['user' => false, 'super_user' => true, 'administrator' => true],
    'po.close' => ['user' => false, 'super_user' => true, 'administrator' => true],
    'period.reopen' => ['user' => false, 'super_user' => false, 'administrator' => true],
    // super_user hanya boleh mengelola akun level user dan akunnya sendiri (dibatasi di UserAccounts).
    'user.manage' => ['user' => false, 'super_user' => true, 'administrator' => true],
    'audit.view' => ['user' => false, 'super_user' => false, 'administrator' => true],
    'settings.manage' => ['user' => false, 'super_user' => false, 'administrator' => true],
    // user dan super_user diberi mcp.use per orang oleh administrator, bukan lewat role.
    'mcp.use' => ['user' => false, 'super_user' => false, 'administrator' => true],
    // query_sql lewat Claude: administrator dan super user, tetap setelah diberi mcp.use.
    'mcp.sql' => ['user' => false, 'super_user' => true, 'administrator' => true],
    // Draft dokumen lewat Claude (create_shipment_draft, create_purchase_order_draft): super user dan administrator, tetap setelah diberi mcp.use.
    'mcp.write' => ['user' => false, 'super_user' => true, 'administrator' => true],
    'mcp.manage' => ['user' => false, 'super_user' => false, 'administrator' => true],
];

it('memberi hak akses sesuai matriks', function () use ($matrix) {
    foreach (Role::cases() as $role) {
        $user = userWithRole($role);

        foreach ($matrix as $permission => $allowed) {
            expect($user->can($permission))
                ->toBe($allowed[$role->value], "{$role->value} / {$permission}");
        }
    }
});

it('hanya membuat tiga role', function () {
    expect(RoleModel::pluck('name')->sort()->values()->all())
        ->toBe(['administrator', 'super_user', 'user']);
});

it('menampilkan nama level di layar', function () {
    expect(userWithRole(Role::SuperUser)->roleLabel())->toBe('Super User')
        ->and(userWithRole(Role::User)->roleLabel())->toBe('User')
        ->and(userWithRole(Role::Administrator)->roleLabel())->toBe('Administrator');
});
