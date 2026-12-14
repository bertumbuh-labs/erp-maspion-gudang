<?php

use App\Enums\Role;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('menampilkan tombol muat ulang di halaman utama', function (string $route) {
    actingAs(administrator());

    get(route($route))->assertOk()->assertSee('Muat ulang halaman')->assertSee('window.location.reload()', false);
})->with([
    'dashboard' => 'dashboard',
    'stok' => 'trx.stock',
    'kartu stok' => 'trx.stock-card',
    'daftar PO' => 'trx.orders.index',
    'PO baru' => 'trx.orders.create',
    'notifikasi' => 'trx.notifications',
    'kunci periode' => 'trx.periods',
    'master data' => 'master.index',
    'bahan baku' => 'master.materials',
    'supplier' => 'master.suppliers',
    'kelola user' => 'admin.users',
    'log audit' => 'admin.audit',
    'pengaturan' => 'admin.settings',
    'akses Claude' => 'admin.claude',
]);

it('meminta konfirmasi sebelum memuat ulang form yang bisa diedit, bukan di daftar', function () {
    actingAs(userWithRole(Role::User));

    get(route('trx.orders.create'))->assertSee('data-confirm="Isian yang belum disimpan akan hilang."', false);
    get(route('trx.orders.index'))->assertDontSee('data-confirm="Isian yang belum disimpan');
});
