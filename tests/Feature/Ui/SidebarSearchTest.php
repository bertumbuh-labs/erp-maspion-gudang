<?php

use App\Enums\Role;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('menampilkan kotak pencarian menu di sidebar beserta kata kunci menu', function () {
    actingAs(userWithRole(Role::User));

    get('/dashboard')
        ->assertOk()
        ->assertSee('Cari menu')
        ->assertSee('Retur produksi')
        ->assertSee('plong potong afalan scrap', false);
});

it('menyembunyikan pencarian menu dari user yang wajib ganti password', function () {
    actingAs(userWithRole(Role::User, ['must_change_password' => true]));

    get('/password/change')->assertOk()->assertDontSee('Cari menu');
});
