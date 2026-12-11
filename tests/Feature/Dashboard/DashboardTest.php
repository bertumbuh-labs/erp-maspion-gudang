<?php

use App\Enums\MovementClass;
use App\Enums\ReceiptSource;
use App\Enums\Role;
use App\Livewire\Dashboard;
use App\Livewire\Dashboard\ActionItems;
use App\Livewire\Dashboard\Arrivals;
use App\Livewire\Dashboard\ContractBalances;
use App\Livewire\Dashboard\MonthlyUsage;
use App\Livewire\Dashboard\StockEndurance;
use App\Models\Division;
use App\Models\Material;
use App\Models\MaterialStockParam;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\UsageHistory;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DashboardData;
use App\Services\Orders\OrderDocuments;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('menampilkan dashboard untuk semua level', function (Role $role) {
    actingAs(userWithRole($role));

    get('/dashboard')
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSee('Daya tahan stok')
        ->assertSee('Perlu tindakan')
        ->assertSee('Kedatangan 30 hari')
        ->assertSee('Pemakaian bulan ini')
        ->assertSee('Sisa order per kontrak');
})->with([Role::User, Role::SuperUser, Role::Administrator]);

it('menolak user tanpa role untuk dashboard', function () {
    actingAs(User::factory()->create());

    get('/dashboard')->assertForbidden();
});

it('memuat tiap bagian dashboard belakangan dengan kerangka sederhana (lazy)', function () {
    actingAs(userWithRole(Role::User));

    get('/dashboard')
        ->assertOk()
        ->assertSee('Memuat Daya tahan stok…')
        ->assertSee('Memuat Sisa order per kontrak…')
        ->assertDontSee('spinner');
});

/**
 * Bahan dengan stok, parameter, dan pemakaian `$monthly` kg per bulan selama `$months` bulan penuh terakhir.
 */
function dashboardMaterial(Warehouse $warehouse, float $stock, float $monthly = 10000, int $months = 12): Material
{
    $material = Material::factory()->create();

    MaterialStockParam::create([
        'material_id' => $material->id, 'warehouse_id' => $warehouse->id, 'movement_class' => MovementClass::Normal, 'buffer_kg' => 0,
        'preferred_supplier_id' => Supplier::factory()->create(['lead_time_days' => 90])->id,
    ]);

    for ($i = 1; $i <= $months; $i++) {
        UsageHistory::create([
            'warehouse_id' => $warehouse->id, 'material_id' => $material->id,
            'period' => CarbonImmutable::now()->startOfMonth()->subMonths($i)->format('Y-m'), 'used_kg' => $monthly,
        ]);
    }

    if ($stock > 0) {
        stockPoster()->post(draftReceipt($warehouse, $material, $stock, now()->subMonths(2)->toDateString()), userWithRole(Role::SuperUser));
    }

    return $material;
}

/**
 * PO yang sudah final dengan satu baris untuk `$division`.
 */
function dashboardOrder(Supplier $supplier, Division $division, Material $material, float $orderedKg, string $contract, array $line = []): PurchaseOrder
{
    $po = PurchaseOrder::create(['supplier_id' => $supplier->id, 'contract_no' => $contract, 'doc_date' => now()->subDays(20)->toDateString(), 'currency' => 'USD']);
    $po->lines()->create(['line_no' => 1, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => $orderedKg] + $line);
    app(OrderDocuments::class)->post($po, userWithRole(Role::SuperUser));

    return $po;
}

beforeEach(function () {
    $this->aa = Warehouse::factory()->create(['code' => 'AA', 'name' => 'Gudang AA']);
    $this->blg = Warehouse::factory()->create(['code' => 'BLG', 'name' => 'Gudang BLG']);
    $this->aaDivision = Division::factory()->create(['warehouse_id' => $this->aa->id]);
    $this->blgDivision = Division::factory()->create(['warehouse_id' => $this->blg->id]);
    $this->supplier = Supplier::factory()->create(['code' => 'YOTO']);
    actingAs(userWithRole(Role::User));
});

it('menampilkan halaman kosong dengan arahan bila belum ada transaksi', function () {
    Livewire::test(StockEndurance::class)->assertSee('Belum ada data stok.');
    Livewire::test(ActionItems::class)->assertSee('Tidak ada ukuran yang perlu ditindaklanjuti hari ini.');
    Livewire::test(Arrivals::class)->assertSee('Belum ada kiriman yang dijadwalkan tiba dalam 30 hari.');
    Livewire::test(MonthlyUsage::class)->assertSee('Belum ada pemakaian bulan ini. Catat pemakaian pertama.');
    Livewire::test(ContractBalances::class)->assertSee('Belum ada order yang berjalan. Catat order pertama.');
});

it('menghitung daya tahan stok dari stok, sisa order, dan pemakaian rata-rata gudang', function () {
    // pemakaian 10 t/bulan, lead time 90 hari => titik order ulang 30 t = 3 bulan
    $material = dashboardMaterial($this->aa, 60000);
    dashboardOrder($this->supplier, $this->aaDivision, $material, 20000, 'SLPT-1');

    $row = app(DashboardData::class)->stockEndurance()[0];

    expect($row->code)->toBe('AA')
        ->and($row->stockTons)->toBe(60.0)
        ->and($row->onOrderTons)->toBe(20.0)
        ->and($row->avgMonthlyTons)->toBe(10.0)
        ->and($row->reorderMonths)->toBe(3.0)
        ->and(round($row->months(), 1))->toBe(8.0)
        ->and($row->level())->toBe('ok')
        ->and($row->onOrder)->toBe([['supplier' => 'YOTO', 'tons' => 20.0]]);

    Livewire::test(StockEndurance::class)->assertSee(['AA', '8,0', 'Aman']);
});

it('memakai status dari view, bukan aturan sendiri', function () {
    // 30 t + 0 order = 3,0 bulan: tepat di titik order ulang (3 bulan) => aman di aturan cadangan,
    // tetapi kurang dari 1,25 x titik order ulang (3,75 bulan) => waspada di view
    dashboardMaterial($this->aa, 30000);
    dashboardMaterial($this->blg, 5000);

    $rows = collect(app(DashboardData::class)->stockEndurance())->keyBy('code');

    expect($rows['AA']->level())->toBe('watch')
        ->and($rows['BLG']->level())->toBe('critical');

    Livewire::test(StockEndurance::class)->assertSee(['Order sekarang', 'Mulai order ±']);
});

it('menandai gudang yang riwayat pemakaiannya belum cukup, bukan mengosongkannya', function () {
    dashboardMaterial($this->aa, 60000);
    dashboardMaterial($this->blg, 60000, months: 2);
    UsageHistory::query()->where('warehouse_id', $this->blg->id)->delete();
    UsageHistory::create(['warehouse_id' => $this->blg->id, 'material_id' => Material::query()->latest('id')->value('id'), 'period' => now()->subMonth()->format('Y-m'), 'used_kg' => 1000]);

    $rows = collect(app(DashboardData::class)->stockEndurance())->keyBy('code');

    expect($rows['AA']->isKnown())->toBeTrue()
        ->and($rows['BLG']->isKnown())->toBeFalse();

    Livewire::test(StockEndurance::class)->assertSee('Data belum cukup');
});

it('menampilkan gudang milik user lebih dulu', function () {
    dashboardMaterial($this->aa, 60000);
    dashboardMaterial($this->blg, 60000);
    actingAs(userWithRole(Role::User, ['warehouse_id' => $this->blg->id]));

    Livewire::test(StockEndurance::class)->assertSeeInOrder(['BLG', 'AA']);
});

it('menyaring per gudang', function () {
    dashboardMaterial($this->aa, 60000);
    dashboardMaterial($this->blg, 60000);

    Livewire::test(StockEndurance::class, ['warehouse' => 'AA'])->assertSee('AA')->assertDontSee('BLG');
});

it('menyusun Perlu tindakan: kritis dulu, dengan alasan dan sisa hari dari pemakaian rata-rata', function () {
    // 10 t/bulan => 0,333 t/hari; stok 3 t cukup untuk 9 hari
    $low = dashboardMaterial($this->aa, 3000);
    // stok 33 t, titik order ulang 30 t, waspada sampai 37,5 t
    $near = dashboardMaterial($this->aa, 33000);
    dashboardMaterial($this->aa, 90000);
    $minus = dashboardMaterial($this->aa, 0);
    stockPoster()->post(draftIssue($this->aa, $this->aaDivision, $minus, 1200, now()->toDateString()), userWithRole(Role::SuperUser), 'belum diinput');

    $items = collect(app(DashboardData::class)->actionItems());

    expect($items->pluck('size')->all())->toBe([$minus->display_name, $low->display_name, $near->display_name])
        ->and($items[0])->toMatchArray(['issue' => 'Stok minus', 'level' => 'critical', 'stock_t' => -1.2, 'days' => 0])
        ->and($items[1])->toMatchArray(['issue' => 'Lewat titik order ulang', 'level' => 'critical', 'days' => 9])
        ->and($items[2])->toMatchArray(['issue' => 'Mendekati titik order ulang', 'level' => 'watch', 'days' => 99]);

    Livewire::test(ActionItems::class)
        ->assertSee('Perlu tindakan (3)')
        ->assertSeeInOrder(['Stok minus', 'Lewat titik order ulang', 'Mendekati titik order ulang'])
        ->assertSee('−1,2 t');
});

it('membatasi Perlu tindakan sampai 8 baris', function () {
    foreach (range(1, 10) as $i) {
        dashboardMaterial($this->aa, 3000);
    }

    Livewire::test(ActionItems::class)
        ->assertSee('Perlu tindakan (10)')
        ->assertSee('Menampilkan 8 dari 10 ukuran.');
});

it('menyaring Perlu tindakan per gudang', function () {
    $inAa = dashboardMaterial($this->aa, 3000);
    $inBlg = dashboardMaterial($this->blg, 3000);

    Livewire::test(ActionItems::class, ['warehouse' => 'BLG'])->assertSee($inBlg->display_name)->assertDontSee($inAa->display_name);
});

it('menampilkan kedatangan per tanggal, dan kiriman yang terlambat tetap muncul', function () {
    $material = dashboardMaterial($this->aa, 60000);
    $po = dashboardOrder($this->supplier, $this->aaDivision, $material, 100000, 'SLPT-9');
    $poLine = $po->lines()->first();

    $shipment = function (string $ref, string $eta, float $kg) use ($poLine, $material) {
        $shipment = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => $ref, 'doc_date' => now()->subDays(30)->toDateString(), 'etd_date' => now()->subDays(25)->toDateString(), 'eta_date' => $eta]);
        $shipment->lines()->create(['po_line_id' => $poLine->id, 'material_id' => $material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => $kg]);
        app(OrderDocuments::class)->post($shipment, userWithRole(Role::SuperUser));
    };

    $shipment('S-LATE', now()->subDays(4)->toDateString(), 12000);
    $shipment('S-SOON', now()->addDays(3)->toDateString(), 25400);
    $shipment('S-FAR', now()->addDays(60)->toDateString(), 99000);

    $rows = collect(app(DashboardData::class)->arrivals());

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['contract' => 'SLPT-9', 'supplier' => 'YOTO', 'warehouse' => 'AA', 'tons' => 12.0, 'overdue' => true])
        ->and($rows[1])->toMatchArray(['tons' => 25.4, 'overdue' => false]);

    Livewire::test(Arrivals::class)
        ->assertSeeInOrder(['Terlambat, belum diterima', 'SLPT-9 · YOTO · AA', '12,0 t', 'SLPT-9 · YOTO · AA', '25,4 t'])
        ->assertDontSee('99,0 t');
});

it('mengurangi kedatangan dengan barang yang sudah diterima', function () {
    $material = dashboardMaterial($this->aa, 60000);
    $poLine = dashboardOrder($this->supplier, $this->aaDivision, $material, 50000, 'SLPT-5')->lines()->first();

    $shipment = Shipment::create(['supplier_id' => $this->supplier->id, 'shipment_ref' => 'S-5', 'doc_date' => now()->subDays(10)->toDateString(), 'etd_date' => now()->subDays(8)->toDateString(), 'eta_date' => now()->addDays(5)->toDateString()]);
    $shipmentLine = $shipment->lines()->create(['po_line_id' => $poLine->id, 'material_id' => $material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 20000]);
    app(OrderDocuments::class)->post($shipment, userWithRole(Role::SuperUser));

    $receipt = Receipt::create(['warehouse_id' => $this->aa->id, 'doc_date' => now()->toDateString(), 'source' => ReceiptSource::ImportShipment, 'shipment_id' => $shipment->id, 'supplier_id' => $this->supplier->id]);
    $receipt->lines()->create(['material_id' => $material->id, 'po_line_id' => $poLine->id, 'shipment_line_id' => $shipmentLine->id, 'received_kg' => 8000, 'quality' => 'good']);
    stockPoster()->post($receipt, userWithRole(Role::SuperUser));

    expect(app(DashboardData::class)->arrivals()[0]['tons'])->toBe(12.0);
});

it('membandingkan pemakaian bulan ini dengan rata-rata 12 bulan, retur mengurangi pemakaian', function () {
    $material = dashboardMaterial($this->aa, 100000);
    dashboardMaterial($this->blg, 100000, monthly: 5000);

    stockPoster()->post(draftIssue($this->aa, $this->aaDivision, $material, 8000, now()->toDateString()), userWithRole(Role::SuperUser));

    $rows = collect(app(DashboardData::class)->usage())->keyBy('code');

    expect($rows['AA'])->toMatchArray(['current' => 8.0, 'average' => 10.0])
        ->and($rows['BLG'])->toMatchArray(['current' => 0.0, 'average' => 5.0]);

    Livewire::test(MonthlyUsage::class)->assertSee('BLG memakai 0,0 t bulan ini, 100% di bawah rata-rata.');
});

it('menjumlahkan sisa order per kontrak, baris yang ditutup kurang tidak dihitung sisa', function () {
    $material = dashboardMaterial($this->aa, 60000);
    $other = Supplier::factory()->create(['code' => 'HUAFON']);

    dashboardOrder($this->supplier, $this->aaDivision, $material, 40000, 'SLPT-A', ['received_before_golive_kg' => 10000]);
    dashboardOrder($other, $this->aaDivision, $material, 30000, 'SLPT-B', ['closed_short_kg' => 5000, 'closed_short_reason' => 'kurang kirim', 'closed_short_at' => now(), 'closed_short_by' => userWithRole(Role::SuperUser)->id]);
    dashboardOrder($other, $this->aaDivision, $material, 10000, 'SLPT-C', ['received_before_golive_kg' => 10000]);

    $rows = collect(app(DashboardData::class)->contractBalances())->keyBy('contract');

    expect($rows->keys()->all())->toEqualCanonicalizing(['SLPT-A', 'SLPT-B'])
        ->and($rows['SLPT-A'])->toMatchArray(['ordered_t' => 40.0, 'received_t' => 10.0, 'remaining_t' => 30.0, 'warehouse' => 'AA'])
        ->and($rows['SLPT-B'])->toMatchArray(['ordered_t' => 25.0, 'received_t' => 0.0, 'remaining_t' => 25.0]);

    Livewire::test(ContractBalances::class)
        ->assertSee('Sisa order YOTO')
        ->assertSee('Sisa order HUAFON')
        ->assertSee('30,0 t')
        ->assertSee('25,0 t');
});

it('mengurutkan sisa order per kolom', function () {
    Livewire::test(ContractBalances::class)
        ->assertSet('sortBy', 'remaining_t')
        ->call('sort', 'contract')
        ->assertSet('sortBy', 'contract')
        ->assertSet('sortDir', 'asc')
        ->call('sort', 'contract')
        ->assertSet('sortDir', 'desc')
        ->call('sort', 'kolom-palsu')
        ->assertSet('sortBy', 'contract');
});

it('mengabaikan pilihan gudang yang tidak dikenal', function () {
    actingAs(userWithRole(Role::User));

    Livewire::test(Dashboard::class)
        ->set('warehouse', 'XX')
        ->assertSet('warehouse', 'all');
});
