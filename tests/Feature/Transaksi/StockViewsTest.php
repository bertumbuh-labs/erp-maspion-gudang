<?php

use App\Enums\MovementClass;
use App\Enums\Role;
use App\Models\Division;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\UsageHistory;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create(['code' => 'AA']);
    $this->division = Division::factory()->create(['warehouse_id' => $this->warehouse->id]);
    $this->user = userWithRole(Role::User);
    $this->superUser = userWithRole(Role::SuperUser);
});

/**
 * Bahan dengan stok, parameter, dan riwayat pemakaian `$monthly` kg per bulan selama `$months` bulan penuh terakhir.
 */
function runwayMaterial(object $test, float $stock, float $monthly = 100, int $months = 12, float $buffer = 0, MovementClass $class = MovementClass::Normal): Material
{
    $material = Material::factory()->create();

    MaterialStockParam::create([
        'material_id' => $material->id, 'warehouse_id' => $test->warehouse->id,
        'movement_class' => $class, 'buffer_kg' => $buffer,
        'preferred_supplier_id' => Supplier::factory()->create(['lead_time_days' => 90])->id,
    ]);

    for ($i = 1; $i <= $months; $i++) {
        UsageHistory::create([
            'warehouse_id' => $test->warehouse->id, 'material_id' => $material->id,
            'period' => CarbonImmutable::now()->startOfMonth()->subMonths($i)->format('Y-m'), 'used_kg' => $monthly,
        ]);
    }

    if ($stock !== 0.0) {
        $receipt = draftReceipt($test->warehouse, $material, abs($stock), '2026-01-01');
        stockPoster()->post($receipt, $test->superUser);

        if ($stock < 0) {
            $receipt->lines()->delete();
            $receipt->delete();
        }
    }

    return $material;
}

function runwayOf(Material $material): object
{
    return DB::table('vw_stock_runway')->where('material_id', $material->id)->first();
}

it('memakai satu aturan status: aman, waspada, kritis dengan titik order ulang dari lead time', function () {
    // pemakaian 100 kg/bulan, lead time 90 hari => titik order ulang 300 kg, waspada di bawah 375 kg
    $safe = runwayMaterial($this, 1000);
    $watch = runwayMaterial($this, 350);
    $critical = runwayMaterial($this, 250);

    expect(runwayOf($safe)->status)->toBe('aman')
        ->and(runwayOf($watch)->status)->toBe('waspada')
        ->and(runwayOf($critical)->status)->toBe('kritis')
        ->and((float) runwayOf($safe)->reorder_point_kg)->toBe(300.0)
        ->and((float) runwayOf($safe)->avg_monthly_kg)->toBe(100.0)
        ->and(round((float) runwayOf($safe)->runway_months, 1))->toBe(10.0)
        ->and(DB::table('vw_reorder_alert')->pluck('material_id')->all())->toContain($watch->id, $critical->id)
        ->and(DB::table('vw_reorder_alert')->pluck('material_id')->all())->not->toContain($safe->id);
});

it('menjadikan stok di bawah buffer kritis walaupun masih di atas titik order ulang', function () {
    $material = runwayMaterial($this, 500, buffer: 600);

    expect(runwayOf($material)->status)->toBe('kritis')
        ->and(runwayOf($material)->alert_reason)->toBe('di_bawah_buffer');
});

it('menghitung sisa order sebagai tambahan stok', function () {
    $material = runwayMaterial($this, 250);

    $supplier = Supplier::factory()->create();
    $po = PurchaseOrder::create(['supplier_id' => $supplier->id, 'contract_no' => 'C1', 'doc_date' => '2026-11-01', 'currency' => 'USD']);
    $po->lines()->create(['line_no' => 1, 'division_id' => $this->division->id, 'material_id' => $material->id, 'ordered_kg' => 100]);
    app(OrderDocuments::class)->post($po, $this->user);

    expect(runwayOf($material)->status)->toBe('waspada')
        ->and((float) runwayOf($material)->open_order_kg)->toBe(100.0);
});

it('menandai stok minus sebagai kritis', function () {
    $material = runwayMaterial($this, 0);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $material, 40, '2026-12-01'), $this->superUser, 'belum diinput');

    expect(runwayOf($material)->status)->toBe('kritis')
        ->and(runwayOf($material)->alert_reason)->toBe('minus');
});

it('tidak menghitung bahan dead atau tanpa pemakaian, dan menandai riwayat kurang dari 3 bulan', function () {
    $dead = runwayMaterial($this, 10, class: MovementClass::Dead);
    $unused = runwayMaterial($this, 10, monthly: 0);
    $short = runwayMaterial($this, 10, months: 2);

    expect(runwayOf($dead)->status)->toBe('tidak_dihitung')
        ->and(runwayOf($unused)->status)->toBe('tidak_dihitung')
        ->and(DB::table('vw_reorder_alert')->pluck('material_id')->all())->not->toContain($dead->id, $unused->id);

    // Riwayat dihitung per gudang: bahan dengan data 2 bulan memakai rata-rata 12 bulan gudang.
    expect(runwayOf($short)->months_available)->toBe(12);

    DB::table('trx_usage_history')->delete();
    UsageHistory::create(['warehouse_id' => $this->warehouse->id, 'material_id' => $short->id, 'period' => CarbonImmutable::now()->startOfMonth()->subMonth()->format('Y-m'), 'used_kg' => 100]);

    expect(runwayOf($short)->status)->toBe('riwayat_kurang');
});

it('menghitung status gudang dari jumlah semua bahan dengan aturan yang sama', function () {
    runwayMaterial($this, 1000);
    runwayMaterial($this, 250);

    $row = DB::table('vw_stock_runway_warehouse')->where('warehouse_code', 'AA')->first();

    // total stok 1250, titik order ulang 600, waspada di bawah 750
    expect((float) $row->stock_good_kg)->toBe(1250.0)
        ->and((float) $row->reorder_point_kg)->toBe(600.0)
        ->and($row->status)->toBe('aman');

    runwayMaterial($this, 10);

    expect(DB::table('vw_stock_runway_warehouse')->where('warehouse_code', 'AA')->value('status'))->toBe('aman');

    runwayMaterial($this, 0);

    expect(DB::table('vw_stock_runway_warehouse')->where('warehouse_code', 'AA')->value('status'))->toBe('waspada');

    $minus = runwayMaterial($this, 0);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $minus, 5, '2026-12-01'), $this->superUser, 'belum diinput');

    expect(DB::table('vw_stock_runway_warehouse')->where('warehouse_code', 'AA')->value('status'))->toBe('kritis');
});

it('menampilkan stok saat ini, pemakaian bulanan, dan saldo bulanan dari buku stok', function () {
    $material = Material::factory()->create();
    stockPoster()->post(draftReceipt($this->warehouse, $material, 1000, '2026-11-10'), $this->user);
    stockPoster()->post(draftIssue($this->warehouse, $this->division, $material, 300, '2026-12-02'), $this->user);
    stockPoster()->post(draftReceipt($this->warehouse, $material, 50, '2026-12-03', 'reject'), $this->user);

    $current = DB::table('vw_stock_current')->where('material_id', $material->id)->orderBy('stock_status')->get();

    expect($current)->toHaveCount(2)
        ->and((float) $current[0]->qty_kg)->toBe(700.0)
        ->and((float) $current[1]->qty_kg)->toBe(50.0);

    $usage = DB::table('vw_monthly_usage')->where('material_id', $material->id)->first();

    expect($usage->period)->toBe('2026-12')
        ->and((float) $usage->used_kg)->toBe(300.0);

    $monthly = DB::table('vw_stock_monthly')->where('material_id', $material->id)->where('stock_status', 'good')->orderBy('month')->get();

    expect((float) $monthly[0]->opening_kg)->toBe(0.0)
        ->and((float) $monthly[0]->closing_kg)->toBe(1000.0)
        ->and((float) $monthly[1]->opening_kg)->toBe(1000.0)
        ->and((float) $monthly[1]->out_kg)->toBe(300.0)
        ->and((float) $monthly[1]->closing_kg)->toBe(700.0);
});

it('mengurangi pemakaian bersih saat pemakaian dibatalkan', function () {
    $material = Material::factory()->create();
    stockPoster()->post(draftReceipt($this->warehouse, $material, 1000, '2026-11-10'), $this->user);
    $issue = draftIssue($this->warehouse, $this->division, $material, 300, '2026-12-02');
    stockPoster()->post($issue, $this->user);

    stockPoster()->void($issue, $this->superUser, 'salah');

    expect(DB::table('vw_monthly_usage')->where('material_id', $material->id)->sum('used_kg'))->toEqual(0);
});
