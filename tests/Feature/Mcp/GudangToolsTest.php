<?php

use App\Enums\ProductComponentType;
use App\Enums\ReceiptSource;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\BomTool;
use App\Mcp\Tools\CariBahanTool;
use App\Mcp\Tools\CekStokTool;
use App\Mcp\Tools\KartuStokTool;
use App\Mcp\Tools\KedatanganTool;
use App\Mcp\Tools\PemakaianTool;
use App\Mcp\Tools\PerformaSupplierTool;
use App\Mcp\Tools\PeringatanTool;
use App\Mcp\Tools\RingkasanGudangTool;
use App\Mcp\Tools\SisaOrderTool;
use App\Models\Alloy;
use App\Models\Division;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductCategory;
use App\Models\ProductComponent;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\UsageHistory;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->admin = administrator();
    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->a3 = Warehouse::factory()->create(['code' => 'A3']);
    $this->divisionAa = Division::factory()->create(['code' => 'AA-LOCAL', 'name' => 'AA Local', 'warehouse_id' => $this->aa->id]);
    $this->divisionA3 = Division::factory()->create(['code' => 'AIII', 'name' => 'Aluminium III', 'warehouse_id' => $this->a3->id]);

    $alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $soft = Temper::factory()->create(['code' => 'H0']);
    $halfHard = Temper::factory()->create(['code' => 'H14']);

    $this->material = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);
    $this->sibling = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $halfHard->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);

    $this->yoto = Supplier::factory()->create(['code' => 'YOTO', 'name' => 'YOTO']);
    $this->ningbo = Supplier::factory()->create(['code' => 'NINGBO-JINYI', 'name' => 'Ningbo Jinyi Import and Export Co., Ltd']);
    $this->orders = app(OrderDocuments::class);
});

function postedContract(object $test, string $contractNo, string $date, float $kg, ?Supplier $supplier = null, ?Division $division = null): PurchaseOrder
{
    $order = PurchaseOrder::create([
        'supplier_id' => ($supplier ?? $test->yoto)->id, 'contract_no' => $contractNo, 'doc_date' => $date, 'currency' => 'USD',
    ]);
    $order->lines()->create(['line_no' => 1, 'division_id' => ($division ?? $test->divisionAa)->id, 'material_id' => $test->material->id, 'ordered_kg' => $kg]);
    $test->orders->post($order, $test->admin);

    return $order;
}

it('mendaftarkan kesepuluh tool dengan nama stabil dan hanya-baca', function () {
    $names = [
        RingkasanGudangTool::class => 'warehouse_summary',
        CariBahanTool::class => 'find_material',
        CekStokTool::class => 'check_stock',
        SisaOrderTool::class => 'open_orders',
        KedatanganTool::class => 'incoming',
        PemakaianTool::class => 'usage',
        PeringatanTool::class => 'reorder_alerts',
        BomTool::class => 'bom',
        KartuStokTool::class => 'stock_card',
        PerformaSupplierTool::class => 'supplier_performance',
    ];

    GudangServer::actingAs($this->admin)->tools()->assertRegistered(array_keys($names));

    foreach ($names as $tool => $name) {
        $definition = (new $tool)->toArray();

        expect($definition['name'])->toBe($name)
            ->and($definition['annotations']['readOnlyHint'])->toBeTrue()
            ->and($definition['annotations']['idempotentHint'])->toBeTrue();
    }
});

it('find_material mencari dari ukuran dan menyaring dengan temper', function () {
    GudangServer::actingAs($this->admin)
        ->tool(CariBahanTool::class, ['query' => '0,5 x 460'])
        ->assertOk()
        ->assertStructuredContentPath('total_rows', 2)
        ->assertSee([$this->material->code, $this->sibling->code]);

    GudangServer::actingAs($this->admin)
        ->tool(CariBahanTool::class, ['query' => '0.50x460', 'temper' => 'soft'])
        ->assertOk()
        ->assertStructuredContentPath('total_rows', 1)
        ->assertStructuredContentPath('materials.0.code', $this->material->code)
        ->assertStructuredContentPath('materials.0.diameter_mm', 460);
});

it('find_material bisa mencari hanya dengan filter dan menjawab apa adanya bila tidak ada', function () {
    GudangServer::actingAs($this->admin)
        ->tool(CariBahanTool::class, ['alloy' => '1100', 'form' => 'circle'])
        ->assertOk()
        ->assertStructuredContentPath('total_rows', 2);

    GudangServer::actingAs($this->admin)
        ->tool(CariBahanTool::class, ['query' => '9,99 x 999'])
        ->assertOk()
        ->assertStructuredContentPath('total_rows', 0)
        ->assertSee('Tidak ada bahan terdaftar yang cocok');
});

it('find_material menolak input kosong atau filter yang tidak dikenal', function () {
    GudangServer::actingAs($this->admin)->tool(CariBahanTool::class, [])->assertHasErrors(['Isi minimal satu']);
    GudangServer::actingAs($this->admin)->tool(CariBahanTool::class, ['alloy' => '9999'])->assertHasErrors(["Alloy '9999' tidak dikenal"]);
    GudangServer::actingAs($this->admin)->tool(CariBahanTool::class, ['temper' => 'keras'])->assertHasErrors(["Temper 'keras' tidak dikenal"]);
});

it('open_orders menjumlah sisa per kontrak dengan yang paling lama di atas', function () {
    postedContract($this, 'SLPT260915', '2026-08-19', 3000);
    postedContract($this, 'SLPT260210', '2026-02-10', 5000);
    postedContract($this, 'NJ-1', '2026-05-01', 7000, $this->ningbo);

    GudangServer::actingAs($this->admin)
        ->tool(SisaOrderTool::class, ['supplier' => 'yoto'])
        ->assertOk()
        ->assertStructuredContentPath('total_open_ton', 8)
        ->assertStructuredContentPath('total_contracts', 2)
        ->assertStructuredContentPath('contracts.0.contract', 'SLPT260210')
        ->assertStructuredContentPath('contracts.0.open_kg', 5000)
        ->assertStructuredContentPath('contracts.1.contract', 'SLPT260915')
        ->assertSee(['Terlama SLPT260210', '8,0 t']);
});

it('open_orders menerima nama supplier bebas, filter divisi, kontrak, dan bahan', function () {
    postedContract($this, 'SLPT260915', '2026-08-19', 3000);
    postedContract($this, 'NJ-1', '2026-05-01', 7000, $this->ningbo, $this->divisionA3);

    GudangServer::actingAs($this->admin)
        ->tool(SisaOrderTool::class, ['supplier' => 'Ningbo Jinyi'])
        ->assertStructuredContentPath('total_open_ton', 7);

    GudangServer::actingAs($this->admin)
        ->tool(SisaOrderTool::class, ['division' => 'aa local'])
        ->assertStructuredContentPath('total_open_ton', 3)
        ->assertStructuredContentPath('contracts.0.divisions', 'AA-LOCAL');

    GudangServer::actingAs($this->admin)
        ->tool(SisaOrderTool::class, ['contract_no' => 'slpt'])
        ->assertStructuredContentPath('total_contracts', 1);

    GudangServer::actingAs($this->admin)
        ->tool(SisaOrderTool::class, ['material' => '0,5 x 460 soft'])
        ->assertStructuredContentPath('total_contracts', 2);

    GudangServer::actingAs($this->admin)
        ->tool(SisaOrderTool::class, ['material' => '0,5 x 460'])
        ->assertSee('Ada beberapa bahan yang cocok');
});

it('open_orders menolak supplier dan divisi yang tidak ada dengan daftar pilihan', function () {
    GudangServer::actingAs($this->admin)
        ->tool(SisaOrderTool::class, ['supplier' => 'TOKO X'])
        ->assertHasErrors(["Supplier 'TOKO X' tidak ada. Pilihan: NINGBO-JINYI, YOTO."]);

    GudangServer::actingAs($this->admin)
        ->tool(SisaOrderTool::class, ['division' => 'XYZ'])
        ->assertHasErrors(["Divisi 'XYZ' tidak ada. Pilihan: AA-LOCAL, AIII."]);

    GudangServer::actingAs($this->admin)
        ->tool(SisaOrderTool::class, ['supplier' => 'YOTO'])
        ->assertOk()
        ->assertSee('Tidak ada sisa order YOTO');
});

it('incoming mendaftar kiriman yang belum diterima, termasuk yang lewat ETA', function () {
    $order = postedContract($this, 'SLPT260915', '2026-08-19', 30000);
    $line = $order->lines()->first();

    foreach ([['SHP-A', now()->addDays(10)], ['SHP-B', now()->subDays(3)], ['SHP-C', now()->addDays(25)]] as [$ref, $eta]) {
        $shipment = Shipment::create(['supplier_id' => $this->yoto->id, 'shipment_ref' => $ref, 'doc_date' => '2026-10-25', 'etd_date' => '2026-10-25', 'eta_date' => $eta->toDateString()]);
        $shipment->lines()->create(['po_line_id' => $line->id, 'material_id' => $this->material->id, 'warehouse_id' => $this->aa->id, 'packing_list_kg' => 1000]);
        $this->orders->post($shipment, $this->admin);
    }

    GudangServer::actingAs($this->admin)
        ->tool(KedatanganTool::class, ['days' => 14])
        ->assertOk()
        ->assertStructuredContentPath('total_shipments', 2)
        ->assertStructuredContentPath('shipments.0.shipment', 'SHP-B')
        ->assertStructuredContentPath('shipments.0.days_late', 3)
        ->assertStructuredContentPath('shipments.1.shipment', 'SHP-A')
        ->assertStructuredContentPath('shipments.1.days_late', 0)
        ->assertStructuredContentPath('total_remaining_ton', 2);

    GudangServer::actingAs($this->admin)
        ->tool(KedatanganTool::class, ['warehouse' => 'A3'])
        ->assertOk()
        ->assertSee('Belum ada jadwal kiriman ke A3');
});

it('incoming menolak jumlah hari di luar jendela 30 hari milik view', function () {
    GudangServer::actingAs($this->admin)
        ->tool(KedatanganTool::class, ['days' => 120])
        ->assertHasErrors(['hanya mencakup 30 hari']);
});

it('usage menjumlah pengeluaran per bulan dan menandai bulan berjalan', function () {
    stockPoster()->post(draftReceipt($this->aa, $this->material, 1000, now()->subDay()->toDateString()), $this->admin);
    stockPoster()->post(draftIssue($this->aa, $this->divisionAa, $this->material, 100, now()->toDateString()), $this->admin);

    GudangServer::actingAs($this->admin)
        ->tool(PemakaianTool::class, ['warehouse' => 'AA', 'division' => 'AA LOCAL', 'months' => 6])
        ->assertOk()
        ->assertStructuredContentPath('per_month.0.period', now()->format('Y-m'))
        ->assertStructuredContentPath('per_month.0.used_kg', 100)
        ->assertStructuredContentPath('per_month.0.is_partial_month', true)
        ->assertStructuredContentPath('average_monthly_ton', null)
        ->assertSee('belum penuh');

    GudangServer::actingAs($this->admin)
        ->tool(PemakaianTool::class, ['material' => '0,5 x 460 soft'])
        ->assertStructuredContentPath('total_used_ton', 0.1);

    GudangServer::actingAs($this->admin)
        ->tool(PemakaianTool::class, ['division' => 'AIII'])
        ->assertStructuredContentPath('per_month', [])
        ->assertSee('Belum ada pemakaian tercatat');
});

it('usage menolak jumlah bulan di luar batas', function () {
    GudangServer::actingAs($this->admin)
        ->tool(PemakaianTool::class, ['months' => 25])
        ->assertHasErrors(['maksimal 24 bulan']);
});

it('reorder_alerts menampilkan bahan kritis lebih dulu dan menyebut yang belum dihitung', function () {
    foreach (range(1, 12) as $i) {
        UsageHistory::create([
            'warehouse_id' => $this->aa->id, 'material_id' => $this->material->id,
            'period' => CarbonImmutable::now()->startOfMonth()->subMonths($i)->format('Y-m'), 'used_kg' => 100,
        ]);
    }

    stockPoster()->post(draftReceipt($this->aa, $this->material, 100, now()->subDay()->toDateString()), $this->admin);

    GudangServer::actingAs($this->admin)
        ->tool(PeringatanTool::class, ['warehouse' => 'AA'])
        ->assertOk()
        ->assertStructuredContentPath('critical_count', 1)
        ->assertStructuredContentPath('alerts.0.status', 'kritis')
        ->assertStructuredContentPath('alerts.0.material_code', $this->material->code)
        ->assertStructuredContentPath('alerts.0.runway_months', 1)
        ->assertSee('1 bahan kritis');

    GudangServer::actingAs($this->admin)
        ->tool(PeringatanTool::class, ['status' => 'waspada'])
        ->assertOk()
        ->assertStructuredContentPath('total_rows', 0);
});

it('reorder_alerts menjawab aman bila tidak ada peringatan dan menolak status yang salah', function () {
    GudangServer::actingAs($this->admin)
        ->tool(PeringatanTool::class)
        ->assertOk()
        ->assertSee('Tidak ada bahan kritis atau waspada');

    GudangServer::actingAs($this->admin)
        ->tool(PeringatanTool::class, ['status' => 'bahaya'])
        ->assertHasErrors(["Status 'bahaya' tidak dikenal"]);
});

it('bom menjawab bahan apa saja yang dipakai produk dan sebaliknya', function () {
    $product = Product::factory()->create([
        'name' => 'EKO 50', 'code' => 'AAL-0065',
        'category_id' => ProductCategory::factory()->create(['name' => 'Panci'])->id,
    ]);
    ProductComponent::factory()->create(['product_id' => $product->id, 'division_id' => $this->divisionAa->id, 'component' => ProductComponentType::Body, 'material_id' => $this->material->id]);
    ProductComponent::factory()->create(['product_id' => $product->id, 'division_id' => $this->divisionAa->id, 'component' => ProductComponentType::Lid, 'material_id' => $this->sibling->id, 'pieces_per_unit' => 2]);

    GudangServer::actingAs($this->admin)
        ->tool(BomTool::class, ['product' => 'Panci EKO 50'])
        ->assertOk()
        ->assertStructuredContentPath('total_rows', 1)
        ->assertStructuredContentPath('products.0.product_code', 'AAL-0065')
        ->assertStructuredContentPath('products.0.boms.0.division', $this->divisionAa->code)
        ->assertStructuredContentPath('products.0.boms.0.components.0.component', 'body')
        ->assertStructuredContentPath('products.0.boms.0.components.0.material_code', $this->material->code)
        ->assertStructuredContentPath('products.0.boms.0.components.1.component', 'tutup')
        ->assertStructuredContentPath('products.0.boms.0.components.1.pieces_per_unit', 2);

    GudangServer::actingAs($this->admin)
        ->tool(BomTool::class, ['material' => '0,5 x 460 soft'])
        ->assertOk()
        ->assertStructuredContentPath('used_by.0.product', 'EKO 50')
        ->assertStructuredContentPath('used_by.0.component', 'body');
});

it('bom menemukan produk dari nama lama dan kode barang jadi, dengan BOM berbeda per divisi', function () {
    $other = Division::factory()->create(['code' => 'AIII-UJI']);
    $product = Product::factory()->create(['name' => 'DANDANG EKONOMI 36', 'code' => 'DANDANG-EKONOMI-36']);
    ProductComponent::factory()->create(['product_id' => $product->id, 'division_id' => $this->divisionAa->id, 'component' => ProductComponentType::Strainer, 'material_id' => $this->material->id]);
    ProductComponent::factory()->create(['product_id' => $product->id, 'division_id' => $other->id, 'component' => ProductComponentType::Strainer, 'material_id' => $this->sibling->id]);
    ProductAlias::factory()->create(['product_id' => $product->id, 'alias' => 'PC.EKO 36', 'division_id' => $this->divisionAa->id]);
    ProductAlias::factory()->create(['product_id' => $product->id, 'alias' => 'DANDANG EKONOMI (B) 36 CM', 'division_id' => $other->id, 'sales_code' => 'DEKOB36']);

    foreach (['eko 36', 'PC.EKO 36', 'dekob36'] as $text) {
        GudangServer::actingAs($this->admin)
            ->tool(BomTool::class, ['product' => $text])
            ->assertOk()
            ->assertStructuredContentPath('total_rows', 1)
            ->assertStructuredContentPath('products.0.product', 'DANDANG EKONOMI 36')
            ->assertStructuredContentPath('products.0.boms.0.division', $this->divisionAa->code)
            ->assertStructuredContentPath('products.0.boms.1.division', 'AIII-UJI')
            ->assertStructuredContentPath('products.0.boms.1.components.0.material_code', $this->sibling->code);
    }

    GudangServer::actingAs($this->admin)
        ->tool(BomTool::class, ['product' => 'DEKOB36', 'division' => 'AIII-UJI'])
        ->assertOk()
        ->assertStructuredContentPath('products.0.boms.0.division', 'AIII-UJI')
        ->assertStructuredContentPath('products.0.boms.0.components.0.material_code', $this->sibling->code);
});

it('bom wajib diisi product atau material dan menjawab apa adanya bila tidak ketemu', function () {
    GudangServer::actingAs($this->admin)->tool(BomTool::class, [])->assertHasErrors(['Isi product']);

    GudangServer::actingAs($this->admin)
        ->tool(BomTool::class, ['product' => 'Tidak Ada'])
        ->assertOk()
        ->assertSee('Tidak ada produk');

    GudangServer::actingAs($this->admin)
        ->tool(BomTool::class, ['material' => '0,5 x 460 soft'])
        ->assertOk()
        ->assertSee('belum dipakai produk mana pun');
});

it('stock_card menghitung saldo awal, masuk, keluar, dan saldo akhir dalam rentang tanggal', function () {
    stockPoster()->post(draftReceipt($this->aa, $this->material, 1000, '2026-11-20'), $this->admin);
    stockPoster()->post(draftReceipt($this->aa, $this->material, 500, '2026-12-01'), $this->admin);
    stockPoster()->post(draftIssue($this->aa, $this->divisionAa, $this->material, 200, '2026-12-02'), $this->admin);

    GudangServer::actingAs($this->admin)
        ->tool(KartuStokTool::class, ['material' => '0,5 x 460 soft', 'warehouse' => 'AA', 'from' => '2026-12-01', 'to' => '2026-12-31'])
        ->assertOk()
        ->assertStructuredContentPath('opening_kg', 1000)
        ->assertStructuredContentPath('total_in_kg', 500)
        ->assertStructuredContentPath('total_out_kg', 200)
        ->assertStructuredContentPath('closing_kg', 1300)
        ->assertStructuredContentPath('total_rows', 2)
        ->assertStructuredContentPath('entries.0.in_kg', 500)
        ->assertStructuredContentPath('entries.1.out_kg', 200)
        ->assertStructuredContentPath('entries.1.balance_kg', 1300)
        ->assertStructuredContentPath('entries.1.division', 'AA-LOCAL');
});

it('stock_card memberi pesan jelas untuk tanggal yang salah dan bahan ambigu', function () {
    GudangServer::actingAs($this->admin)
        ->tool(KartuStokTool::class, ['material' => '0,5 x 460 soft', 'from' => '01/12/2026'])
        ->assertHasErrors(['TTTT-BB-HH']);

    GudangServer::actingAs($this->admin)
        ->tool(KartuStokTool::class, ['material' => '0,5 x 460 soft', 'from' => '2026-12-10', 'to' => '2026-12-01'])
        ->assertHasErrors(['Tanggal akhir tidak boleh sebelum tanggal awal']);

    GudangServer::actingAs($this->admin)
        ->tool(KartuStokTool::class, ['material' => '0,5 x 460'])
        ->assertSee('Ada beberapa bahan yang cocok');
});

it('membatasi keluaran 200 baris dan menyebut jumlah totalnya', function () {
    Material::factory()->count(203)->create(['alloy_id' => $this->material->alloy_id, 'temper_id' => $this->material->temper_id, 'form' => 'circle']);

    GudangServer::actingAs($this->admin)
        ->tool(CariBahanTool::class, ['alloy' => '1100'])
        ->assertOk()
        ->assertStructuredContentPath('total_rows', 205)
        ->assertStructuredContentPath('truncated', true)
        ->assertSee('ditampilkan 200 pertama');
});

it('tidak ada tool yang membocorkan data user atau memakai tabel mentah', function () {
    foreach (glob(app_path('Mcp/Tools/*.php')) as $file) {
        expect(file_get_contents($file))
            ->not->toMatch('/table\(\s*[\'"](?!vw_|information_schema\.columns)/', basename($file))
            ->not->toContain('users')
            ->not->toMatch('/[\'"](email|created_by|updated_by)[\'"]/', basename($file));
    }
});

function shipmentFor(object $test, Supplier $supplier, string $ref, string $eta, ?string $arrival, float $kg = 1000): Shipment
{
    $order = postedContract($test, 'K-'.$ref, '2026-08-19', 30000, $supplier);
    $shipment = Shipment::create([
        'supplier_id' => $supplier->id, 'shipment_ref' => $ref, 'doc_date' => '2026-10-01', 'etd_date' => CarbonImmutable::parse($eta)->subDays(20)->toDateString(),
        'eta_date' => $eta, 'arrival_date' => $arrival,
    ]);
    $shipment->lines()->create(['po_line_id' => $order->lines()->first()->id, 'material_id' => $test->material->id, 'warehouse_id' => $test->aa->id, 'packing_list_kg' => $kg]);
    $test->orders->post($shipment, $test->admin);

    return $shipment->fresh();
}

it('supplier_performance menghitung telat, tepat waktu, dan yang belum tiba per supplier', function () {
    $today = CarbonImmutable::now();

    shipmentFor($this, $this->yoto, 'A', $today->subDays(40)->toDateString(), $today->subDays(39)->toDateString());
    shipmentFor($this, $this->yoto, 'B', $today->subDays(30)->toDateString(), $today->subDays(20)->toDateString());
    shipmentFor($this, $this->yoto, 'C', $today->subDays(20)->toDateString(), null);
    $ningbo = shipmentFor($this, $this->ningbo, 'D', $today->subDays(15)->toDateString(), $today->subDays(15)->toDateString(), 500);

    $line = $ningbo->lines()->first();
    $receipt = Receipt::create(['warehouse_id' => $this->aa->id, 'doc_date' => $today->subDays(15)->toDateString(), 'source' => ReceiptSource::ImportShipment, 'shipment_id' => $ningbo->id, 'supplier_id' => $this->ningbo->id]);
    $receipt->lines()->create(['material_id' => $this->material->id, 'po_line_id' => $line->po_line_id, 'shipment_line_id' => $line->id, 'received_kg' => 495, 'quality' => 'good']);
    stockPoster()->post($receipt, $this->admin);

    GudangServer::actingAs($this->admin)
        ->tool(PerformaSupplierTool::class)
        ->assertOk()
        ->assertStructuredContentPath('total_suppliers', 2)
        ->assertStructuredContentPath('suppliers.0.supplier', 'YOTO')
        ->assertStructuredContentPath('suppliers.0.shipments', 3)
        ->assertStructuredContentPath('suppliers.0.arrived', 2)
        ->assertStructuredContentPath('suppliers.0.late', 1)
        ->assertStructuredContentPath('suppliers.0.on_time', 1)
        ->assertStructuredContentPath('suppliers.0.on_time_pct', 50)
        ->assertStructuredContentPath('suppliers.0.avg_days_late', 5.5)
        ->assertStructuredContentPath('suppliers.0.max_days_late', 10)
        ->assertStructuredContentPath('suppliers.0.not_arrived_overdue', 1)
        ->assertStructuredContentPath('suppliers.1.supplier', 'NINGBO-JINYI')
        ->assertStructuredContentPath('suppliers.1.on_time_pct', 100)
        ->assertStructuredContentPath('suppliers.1.received_ton', 0.495)
        ->assertStructuredContentPath('suppliers.1.weight_diff_pct', -1)
        ->assertStructuredContentPath('latest_late_shipments.0.shipment', 'B')
        ->assertStructuredContentPath('latest_late_shipments.0.days_late', 10);

    GudangServer::actingAs($this->admin)
        ->tool(PerformaSupplierTool::class, ['supplier' => 'ningbo jinyi'])
        ->assertStructuredContentPath('total_suppliers', 1)
        ->assertStructuredContentPath('suppliers.0.supplier', 'NINGBO-JINYI');
});

it('supplier_performance memakai tanggal penerimaan pertama bila tanggal tiba kosong dan membatasi bulan', function () {
    $today = CarbonImmutable::now();
    $shipment = shipmentFor($this, $this->yoto, 'E', $today->subDays(10)->toDateString(), null);

    $line = $shipment->lines()->first();
    $receipt = Receipt::create(['warehouse_id' => $this->aa->id, 'doc_date' => $today->subDays(5)->toDateString(), 'source' => ReceiptSource::ImportShipment, 'shipment_id' => $shipment->id, 'supplier_id' => $this->yoto->id]);
    $receipt->lines()->create(['material_id' => $this->material->id, 'po_line_id' => $line->po_line_id, 'shipment_line_id' => $line->id, 'received_kg' => 1000, 'quality' => 'good']);
    stockPoster()->post($receipt, $this->admin);

    shipmentFor($this, $this->yoto, 'LAMA', $today->subMonths(6)->toDateString(), $today->subMonths(6)->toDateString());

    GudangServer::actingAs($this->admin)
        ->tool(PerformaSupplierTool::class, ['months' => 2])
        ->assertStructuredContentPath('suppliers.0.shipments', 1)
        ->assertStructuredContentPath('suppliers.0.late', 1)
        ->assertStructuredContentPath('suppliers.0.max_days_late', 5);

    GudangServer::actingAs($this->admin)
        ->tool(PerformaSupplierTool::class, ['months' => 12])
        ->assertStructuredContentPath('suppliers.0.shipments', 2);

    GudangServer::actingAs($this->admin)->tool(PerformaSupplierTool::class, ['months' => 99])->assertHasErrors(['maksimal 36 bulan']);
    GudangServer::actingAs($this->admin)->tool(PerformaSupplierTool::class, ['supplier' => 'TOKO X'])->assertHasErrors(["Supplier 'TOKO X' tidak ada"]);
});

it('supplier_performance menjawab apa adanya bila belum ada kiriman', function () {
    GudangServer::actingAs($this->admin)
        ->tool(PerformaSupplierTool::class)
        ->assertOk()
        ->assertSee('Belum ada kiriman');
});
