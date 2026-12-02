<?php

use App\Models\Material;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;

it('mengosongkan master tetapi menyisakan user dan gudang', function () {
    $warehouse = Warehouse::factory()->create();
    $user = User::factory()->create(['warehouse_id' => $warehouse->id]);
    Material::factory()->create();
    Product::factory()->create();
    Supplier::factory()->create();

    $this->artisan('master:reset', ['--force' => true])->assertSuccessful();

    expect(Material::withTrashed()->count())->toBe(0)
        ->and(Product::withTrashed()->count())->toBe(0)
        ->and(Supplier::withTrashed()->count())->toBe(0)
        ->and(Warehouse::find($warehouse->id))->not->toBeNull()
        ->and(User::find($user->id))->not->toBeNull();
});

it('memulai ID dari 1 lagi setelah reset', function () {
    Material::factory()->create();
    $this->artisan('master:reset', ['--force' => true])->assertSuccessful();

    expect(Material::factory()->create()->id)->toBe(1);
});

it('tidak mengosongkan apa pun bila pengguna menolak konfirmasi', function () {
    Material::factory()->create();

    $this->artisan('master:reset')->expectsConfirmation('Kosongkan semua tabel di atas? Tindakan ini tidak bisa dibatalkan.', 'no')
        ->assertSuccessful();

    expect(Material::count())->toBe(1);
});
