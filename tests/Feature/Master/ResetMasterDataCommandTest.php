<?php

use App\Models\Division;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductComponent;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

function purchaseOrderForReset(Material $material): PurchaseOrder
{
    $order = PurchaseOrder::create([
        'supplier_id' => Supplier::factory()->create()->id, 'contract_no' => 'RST-001', 'doc_date' => '2026-12-01', 'currency' => 'USD',
    ]);
    $order->lines()->create(['line_no' => 1, 'division_id' => Division::factory()->create()->id, 'material_id' => $material->id, 'ordered_kg' => 100]);

    return $order;
}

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

it('mereset produk saja tanpa menyentuh bahan dan transaksi', function () {
    $material = Material::factory()->create();
    $product = Product::factory()->create();
    ProductComponent::factory()->create(['product_id' => $product->id, 'material_id' => $material->id]);
    ProductAlias::factory()->create(['product_id' => $product->id]);
    $order = purchaseOrderForReset($material);

    $this->artisan('master:reset', ['--produk' => true, '--force' => true])->assertSuccessful();

    expect(Product::withTrashed()->count())->toBe(0)
        ->and(ProductComponent::count())->toBe(0)
        ->and(ProductAlias::count())->toBe(0)
        ->and(DB::table('md_product_divisions')->count())->toBe(0)
        ->and(Material::find($material->id))->not->toBeNull()
        ->and(PurchaseOrder::find($order->id))->not->toBeNull()
        ->and(Product::factory()->create()->id)->toBe(1);
});

it('menolak reset produk bila ada pemakaian yang mencatat produk', function () {
    $product = Product::factory()->create();
    $issue = draftIssue(Warehouse::factory()->create(), Division::factory()->create(), Material::factory()->create(), 10);
    $issue->lines()->update(['product_id' => $product->id]);

    $this->artisan('master:reset', ['--produk' => true, '--force' => true])->assertFailed();

    expect(Product::count())->toBe(1);
});

it('menolak reset penuh bila transaksi sudah ada dan menyarankan --produk', function () {
    purchaseOrderForReset(Material::factory()->create());

    $this->artisan('master:reset', ['--force' => true])
        ->expectsOutputToContain('--produk')
        ->assertFailed();
});

it('mengosongkan master dan seluruh transaksi pada reset --semua tanpa menyentuh user dan gudang', function () {
    $warehouse = Warehouse::factory()->create();
    $user = User::factory()->create(['warehouse_id' => $warehouse->id]);
    $material = Material::factory()->create();
    $order = purchaseOrderForReset($material);
    draftIssue($warehouse, Division::factory()->create(), $material, 10);
    DB::table('trx_login_logs')->insert(['user_id' => $user->id, 'username_input' => 'admin', 'status' => 'success', 'created_at' => now()]);

    $this->artisan('master:reset', ['--semua' => true, '--force' => true])->assertSuccessful();

    expect(Material::withTrashed()->count())->toBe(0)
        ->and(PurchaseOrder::count())->toBe(0)
        ->and(DB::table('trx_purchase_order_lines')->count())->toBe(0)
        ->and(DB::table('trx_issues')->count())->toBe(0)
        ->and(DB::table('trx_document_counters')->count())->toBe(0)
        ->and(Warehouse::find($warehouse->id))->not->toBeNull()
        ->and(User::find($user->id))->not->toBeNull()
        ->and(DB::table('trx_login_logs')->count())->toBe(1);
});

it('menolak --produk dan --semua bersamaan', function () {
    $this->artisan('master:reset', ['--produk' => true, '--semua' => true, '--force' => true])->assertFailed();
});
