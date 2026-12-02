<?php

use App\Enums\ReceiptSource;
use App\Enums\Role;
use App\Enums\StockStatus;
use App\Models\Division;
use App\Models\Issue;
use App\Models\Material;
use App\Models\Receipt;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockBalance;
use App\Services\Stock\StockPoster;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->seed(RolePermissionSeeder::class))
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

function userWithRole(Role $role, array $attributes = []): User
{
    return User::factory()->role($role)->create($attributes);
}

function administrator(array $attributes = []): User
{
    return userWithRole(Role::Administrator, $attributes);
}

/*
|--------------------------------------------------------------------------
| Helper transaksi stok
|--------------------------------------------------------------------------
*/

function stockPoster(): StockPoster
{
    return app(StockPoster::class);
}

function draftReceipt(Warehouse $warehouse, Material $material, float $kg, string $date = '2026-12-01', string $quality = 'good'): Receipt
{
    $receipt = Receipt::create([
        'warehouse_id' => $warehouse->id,
        'doc_date' => $date,
        'source' => ReceiptSource::Other,
    ]);

    $receipt->lines()->create(['material_id' => $material->id, 'received_kg' => $kg, 'quality' => $quality]);

    return $receipt;
}

function draftIssue(Warehouse $warehouse, Division $division, Material $material, float $kg, string $date = '2026-12-02'): Issue
{
    $issue = Issue::create([
        'warehouse_id' => $warehouse->id,
        'division_id' => $division->id,
        'doc_date' => $date,
    ]);

    $issue->lines()->create(['material_id' => $material->id, 'issued_kg' => $kg]);

    return $issue;
}

function stockOf(Warehouse $warehouse, Material $material, StockStatus $status = StockStatus::Good): float
{
    return app(StockBalance::class)->current($warehouse->id, $material->id, $status);
}
