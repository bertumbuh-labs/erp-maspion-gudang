<?php

use App\Enums\ReceiptSource;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\RekonsiliasiOrderTool;
use App\Mcp\Tools\SaranOrderTool;
use App\Mcp\Tools\StatusPeriodeTool;
use App\Models\Alloy;
use App\Models\Division;
use App\Models\Material;
use App\Models\PeriodClosing;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\UsageHistory;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use Carbon\CarbonImmutable;

/**
 * po_reconciliation, reorder_suggestion, dan period_closing_status (docs 06): tool baca untuk perencanaan.
 */
beforeEach(function () {
    $this->admin = administrator();
    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->a3 = Warehouse::factory()->create(['code' => 'A3']);
    $this->divisionAa = Division::factory()->create(['code' => 'AA-LOCAL', 'name' => 'AA Local', 'warehouse_id' => $this->aa->id]);

    $alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $soft = Temper::factory()->create(['code' => 'H0']);
    $this->material = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);

    $this->yoto = Supplier::factory()->create(['code' => 'YOTO', 'name' => 'YOTO']);
    $this->shenma = Supplier::factory()->create(['code' => 'SHENMA', 'name' => 'SHENMA']);
    $this->orders = app(OrderDocuments::class);
});

function reconciledContract(object $test, string $contractNo, string $date, float $kg, float $beforeGoLiveKg = 0, ?Supplier $supplier = null): PurchaseOrder
{
    $order = PurchaseOrder::create(['supplier_id' => ($supplier ?? $test->yoto)->id, 'contract_no' => $contractNo, 'doc_date' => $date, 'currency' => 'USD']);
    $order->lines()->create([
        'line_no' => 1, 'division_id' => $test->divisionAa->id, 'material_id' => $test->material->id,
        'ordered_kg' => $kg, 'received_before_golive_kg' => $beforeGoLiveKg,
    ]);
    $test->orders->post($order, $test->admin);

    return $order->fresh();
}

function reconciledShipment(object $test, PurchaseOrder $order, string $ref, float $packingKg, ?float $receivedKg = null): Shipment
{
    $shipment = Shipment::create(['supplier_id' => $order->supplier_id, 'shipment_ref' => $ref, 'doc_date' => '2026-10-01', 'eta_date' => '2026-11-01']);
    $shipment->lines()->create(['po_line_id' => $order->lines()->first()->id, 'material_id' => $test->material->id, 'warehouse_id' => $test->aa->id, 'packing_list_kg' => $packingKg]);
    $test->orders->post($shipment, $test->admin);

    if ($receivedKg !== null) {
        $line = $shipment->lines()->first();
        $receipt = Receipt::create(['warehouse_id' => $test->aa->id, 'doc_date' => '2026-11-05', 'source' => ReceiptSource::ImportShipment, 'shipment_id' => $shipment->id, 'supplier_id' => $order->supplier_id]);
        $receipt->lines()->create(['material_id' => $test->material->id, 'po_line_id' => $line->po_line_id, 'shipment_line_id' => $line->id, 'received_kg' => $receivedKg, 'quality' => 'good']);
        stockPoster()->post($receipt, $test->admin);
    }

    return $shipment->fresh();
}

function reconciliationScenario(object $test): void
{
    $open = reconciledContract($test, 'SLPT-K1', '2026-08-01', 20000);
    reconciledShipment($test, $open, 'S1', 12000, 12100);
    reconciledShipment($test, $open, 'S2', 5000);

    reconciledContract($test, 'SLPT-K2', '2026-09-01', 3000, 3000);
    reconciledContract($test, 'SLPT-K3', '2026-09-15', 1000, 1500, $test->shenma);
}

it('po_reconciliation membandingkan dipesan, dikirim, dalam perjalanan, diterima, dan sisa per kontrak', function () {
    reconciliationScenario($this);

    GudangServer::actingAs($this->admin)
        ->tool(RekonsiliasiOrderTool::class, ['supplier' => 'yoto'])
        ->assertOk()
        ->assertStructuredContentPath('total_contracts', 1)
        ->assertStructuredContentPath('contracts.0.contract', 'SLPT-K1')
        ->assertStructuredContentPath('contracts.0.ordered_kg', 20000)
        ->assertStructuredContentPath('contracts.0.shipped_kg', 17000)
        ->assertStructuredContentPath('contracts.0.in_transit_kg', 5000)
        ->assertStructuredContentPath('contracts.0.received_kg', 12100)
        ->assertStructuredContentPath('contracts.0.receipt_diff_kg', 100)
        ->assertStructuredContentPath('contracts.0.open_kg', 7900)
        ->assertStructuredContentPath('contracts.0.not_shipped_kg', 2900)
        ->assertSee('Timbang penerimaan lebih 100 kg');
});

it('po_reconciliation menandai kontrak yang diterima melebihi order dan menyembunyikan yang selesai', function () {
    reconciliationScenario($this);

    GudangServer::actingAs($this->admin)
        ->tool(RekonsiliasiOrderTool::class, [])
        ->assertStructuredContentPath('total_contracts', 2)
        ->assertStructuredContentPath('flagged_contracts', 2)
        ->assertStructuredContentPath('contracts.1.contract', 'SLPT-K3')
        ->assertStructuredContentPath('contracts.1.open_kg', -500)
        ->assertSee('1 baris diterima melebihi order')
        ->assertDontSee('SLPT-K2');

    GudangServer::actingAs($this->admin)
        ->tool(RekonsiliasiOrderTool::class, ['include_completed' => true])
        ->assertStructuredContentPath('total_contracts', 3)
        ->assertSee('SLPT-K2');
});

it('po_reconciliation menandai kiriman yang melebihi sisa order', function () {
    $order = reconciledContract($this, 'SLPT-K4', '2026-09-20', 5000);
    reconciledShipment($this, $order, 'S9', 6000);

    GudangServer::actingAs($this->admin)
        ->tool(RekonsiliasiOrderTool::class, ['contract_no' => 'K4'])
        ->assertStructuredContentPath('contracts.0.issues.0', '1 baris dikirim melebihi sisa order.')
        ->assertStructuredContentPath('contracts.0.not_shipped_kg', 0);
});

it('po_reconciliation dengan satu kontrak menampilkan rincian per baris, termasuk yang sudah selesai', function () {
    reconciliationScenario($this);

    GudangServer::actingAs($this->admin)
        ->tool(RekonsiliasiOrderTool::class, ['contract_no' => 'SLPT-K2'])
        ->assertStructuredContentPath('total_contracts', 1)
        ->assertStructuredContentPath('contracts.0.open_kg', 0)
        ->assertStructuredContentPath('lines.0.division', 'AA-LOCAL')
        ->assertStructuredContentPath('lines.0.received_before_golive_kg', 3000)
        ->assertStructuredContentPath('lines.0.open_kg', 0);

    GudangServer::actingAs($this->admin)
        ->tool(RekonsiliasiOrderTool::class, ['contract_no' => 'SLPT-K'])
        ->assertStructuredContentPath('total_contracts', 3)
        ->assertStructuredContent(fn ($json) => $json->missing('lines')->etc());
});

it('po_reconciliation tidak menghitung draft dan menolak supplier yang tidak ada', function () {
    PurchaseOrder::create(['supplier_id' => $this->yoto->id, 'contract_no' => 'DRAFT-K', 'doc_date' => '2026-10-01', 'currency' => 'USD'])
        ->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->material->id, 'ordered_kg' => 9000]);

    GudangServer::actingAs($this->admin)
        ->tool(RekonsiliasiOrderTool::class, [])
        ->assertStructuredContentPath('total_contracts', 0)
        ->assertSee('Tidak ada kontrak yang cocok');

    GudangServer::actingAs($this->admin)->tool(RekonsiliasiOrderTool::class, ['supplier' => 'TOKO X'])->assertHasErrors(["Supplier 'TOKO X' tidak ada"]);
});

function usageForReorder(object $test, float $monthlyKg = 100): void
{
    foreach (range(1, 12) as $i) {
        UsageHistory::create([
            'warehouse_id' => $test->aa->id, 'material_id' => $test->material->id,
            'period' => CarbonImmutable::now()->startOfMonth()->subMonths($i)->format('Y-m'), 'used_kg' => $monthlyKg,
        ]);
    }
}

it('reorder_suggestion menghitung target dari titik order ulang dan cover lalu membulatkan ke atas', function () {
    usageForReorder($this);
    stockPoster()->post(draftReceipt($this->aa, $this->material, 100, now()->subDay()->toDateString()), $this->admin);

    $response = GudangServer::actingAs($this->admin)->tool(SaranOrderTool::class, ['warehouse' => 'AA']);

    $response->assertOk()
        ->assertStructuredContentPath('suggestions.0.status', 'kritis')
        ->assertStructuredContentPath('suggestions.0.material_code', $this->material->code)
        ->assertStructuredContentPath('suggestions.0.reorder_point_kg', 300)
        ->assertStructuredContentPath('suggestions.0.position_kg', 100)
        ->assertStructuredContentPath('suggestions.0.target_kg', 600)
        ->assertStructuredContentPath('suggestions.0.suggested_order_kg', 500)
        ->assertStructuredContentPath('total_suggested_ton', 0.5)
        ->assertStructuredContentPath('per_warehouse.0.materials', 1)
        ->assertSee('1 bahan disarankan diorder');
});

it('reorder_suggestion mengikuti cover_months dan pembulatan, dan mengurangi sisa order yang berjalan', function () {
    usageForReorder($this);
    stockPoster()->post(draftReceipt($this->aa, $this->material, 100, now()->subDay()->toDateString()), $this->admin);

    GudangServer::actingAs($this->admin)
        ->tool(SaranOrderTool::class, ['cover_months' => 6, 'round_to_kg' => 100])
        ->assertStructuredContentPath('suggestions.0.target_kg', 900)
        ->assertStructuredContentPath('suggestions.0.suggested_order_kg', 800);

    GudangServer::actingAs($this->admin)
        ->tool(SaranOrderTool::class, ['cover_months' => 0, 'round_to_kg' => 1])
        ->assertStructuredContentPath('suggestions.0.suggested_order_kg', 200);

    reconciledContract($this, 'SLPT-OPEN', '2026-09-01', 150);

    GudangServer::actingAs($this->admin)
        ->tool(SaranOrderTool::class, ['round_to_kg' => 50])
        ->assertStructuredContentPath('suggestions.0.open_order_kg', 150)
        ->assertStructuredContentPath('suggestions.0.position_kg', 250)
        ->assertStructuredContentPath('suggestions.0.suggested_order_kg', 350);
});

it('reorder_suggestion menyaring status dan gudang, dan menjawab tidak ada saran bila semua aman', function () {
    usageForReorder($this);
    stockPoster()->post(draftReceipt($this->aa, $this->material, 100, now()->subDay()->toDateString()), $this->admin);

    GudangServer::actingAs($this->admin)->tool(SaranOrderTool::class, ['status' => 'waspada'])->assertStructuredContentPath('total_rows', 0);
    GudangServer::actingAs($this->admin)->tool(SaranOrderTool::class, ['warehouse' => 'A3'])->assertStructuredContentPath('total_rows', 0)->assertSee('tidak ada saran order');
});

it('reorder_suggestion menolak input yang tidak valid', function () {
    GudangServer::actingAs($this->admin)->tool(SaranOrderTool::class, ['status' => 'aman'])->assertHasErrors(["Status 'aman' tidak dikenal"]);
    GudangServer::actingAs($this->admin)->tool(SaranOrderTool::class, ['cover_months' => 24])->assertHasErrors(['maksimal 12 bulan']);
    GudangServer::actingAs($this->admin)->tool(SaranOrderTool::class, ['round_to_kg' => 0])->assertHasErrors(['minimal 1 kg']);
    GudangServer::actingAs($this->admin)->tool(SaranOrderTool::class, ['warehouse' => 'XX'])->assertHasErrors(["Gudang 'XX' tidak ada"]);
});

it('period_closing_status membedakan terkunci, dibuka kembali, dan belum ditutup', function () {
    PeriodClosing::create(['warehouse_id' => $this->aa->id, 'period' => '2026-08', 'closed_at' => now(), 'closed_by' => $this->admin->id]);
    PeriodClosing::create(['warehouse_id' => $this->aa->id, 'period' => '2026-07', 'closed_at' => now(), 'closed_by' => $this->admin->id]);
    PeriodClosing::create([
        'warehouse_id' => $this->a3->id, 'period' => '2026-08', 'closed_at' => now(), 'closed_by' => $this->admin->id,
        'reopened_at' => now(), 'reopened_by' => $this->admin->id, 'reopen_reason' => 'Koreksi penerimaan',
    ]);

    GudangServer::actingAs($this->admin)
        ->tool(StatusPeriodeTool::class, ['date' => '2026-08-15'])
        ->assertOk()
        ->assertStructuredContentPath('period', '2026-08')
        ->assertStructuredContentPath('warehouses.0.warehouse', 'A3')
        ->assertStructuredContentPath('warehouses.0.state', 'dibuka_kembali')
        ->assertStructuredContentPath('warehouses.0.is_locked', false)
        ->assertStructuredContentPath('warehouses.0.reopen_reason', 'Koreksi penerimaan')
        ->assertStructuredContentPath('warehouses.1.warehouse', 'AA')
        ->assertStructuredContentPath('warehouses.1.state', 'terkunci')
        ->assertStructuredContentPath('warehouses.1.is_locked', true)
        ->assertStructuredContentPath('warehouses.1.latest_locked_period', '2026-08')
        ->assertStructuredContentPath('warehouses.1.recent_locked_periods', ['2026-08', '2026-07'])
        ->assertSee(['TERKUNCI di gudang AA', 'PO dan kiriman tidak terkena']);

    GudangServer::actingAs($this->admin)
        ->tool(StatusPeriodeTool::class, ['date' => '2026-09-15', 'warehouse' => 'AA'])
        ->assertStructuredContentPath('warehouses.0.state', 'belum_ditutup')
        ->assertStructuredContentPath('warehouses.0.latest_locked_period', '2026-08')
        ->assertSee('terbuka di semua gudang');
});

it('period_closing_status memakai hari ini bila tanggal kosong dan menolak input yang salah', function () {
    GudangServer::actingAs($this->admin)
        ->tool(StatusPeriodeTool::class, [])
        ->assertStructuredContentPath('date', now()->toDateString())
        ->assertStructuredContentPath('period', now()->format('Y-m'));

    GudangServer::actingAs($this->admin)->tool(StatusPeriodeTool::class, ['date' => '15/08/2026'])->assertHasErrors(['YYYY-MM-DD']);
    GudangServer::actingAs($this->admin)->tool(StatusPeriodeTool::class, ['warehouse' => 'XX'])->assertHasErrors(["Gudang 'XX' tidak ada"]);
});

it('menandai ketiga tool baru sebagai hanya-baca dengan nama stabil', function () {
    GudangServer::actingAs($this->admin)->tools()->assertRegistered([RekonsiliasiOrderTool::class, SaranOrderTool::class, StatusPeriodeTool::class]);

    foreach ([RekonsiliasiOrderTool::class => 'po_reconciliation', SaranOrderTool::class => 'reorder_suggestion', StatusPeriodeTool::class => 'period_closing_status'] as $tool => $name) {
        $definition = (new $tool)->toArray();

        expect($definition['name'])->toBe($name)
            ->and($definition['annotations']['readOnlyHint'])->toBeTrue()
            ->and($definition['annotations']['idempotentHint'])->toBeTrue();
    }
});
