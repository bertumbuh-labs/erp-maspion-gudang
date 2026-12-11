<?php

use App\Enums\Role;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('menampilkan peringatan mode percobaan hanya saat bukan database produksi', function () {
    actingAs(userWithRole(Role::User));

    config(['erp.databases.prod' => 'database_lain']);
    get('/dashboard')->assertOk()->assertSee('Mode percobaan');

    config(['erp.databases.prod' => config('database.connections.pgsql.database')]);
    get('/dashboard')->assertOk()->assertDontSee('Mode percobaan');
});
