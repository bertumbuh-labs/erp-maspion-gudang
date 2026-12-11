<?php

use App\Enums\Role;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\Tulis\BuatDraftKirimanTool;
use App\Models\Alloy;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\McpLog;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\StockLedgerEntry;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

/**
 * create_shipment_draft (docs 06): tool tulis untuk super user dan administrator. Hasilnya selalu draft.
 */
function shipmentToolCall(string $method, array $params = []): TestResponse
{
    return test()->postJson('/mcp/gudang', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Accept' => 'application/json, text/event-stream']);
}

beforeEach(function () {
    $this->admin = administrator();
    $this->superUser = userWithRole(Role::SuperUser);
    $this->orders = app(OrderDocuments::class);

    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->a3 = Warehouse::factory()->create(['code' => 'A3']);
    $this->divisionAa = Division::factory()->create(['code' => 'AA-LOCAL', 'name' => 'AA Local', 'warehouse_id' => $this->aa->id]);
    $this->divisionA3 = Division::factory()->create(['code' => 'AIII', 'name' => 'Aluminium III', 'warehouse_id' => $this->a3->id]);

    $alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $soft = Temper::factory()->create(['code' => 'H0']);
    $this->soft = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);
    $this->wide = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.6, 'diameter_mm' => 500]);

    $this->yoto = Supplier::factory()->create(['code' => 'YOTO', 'name' => 'YOTO']);
    $this->ningbo = Supplier::factory()->create(['code' => 'NINGBO-JINYI', 'name' => 'Ningbo Jinyi']);

    $this->order = shipmentTestOrder($this, 'SLPT260915', $this->yoto, [
        [$this->soft, $this->divisionAa, 20000],
        [$this->wide, $this->divisionA3, 10000],
    ]);

    RateLimiter::clear('mcp-create-shipment:'.$this->admin->id);
    RateLimiter::clear('mcp-create-shipment:'.$this->superUser->id);
});

/**
 * @param  list<array{0: Material, 1: Division, 2: float}>  $lines
 */
function shipmentTestOrder(object $test, string $contractNo, Supplier $supplier, array $lines, bool $post = true): PurchaseOrder
{
    $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'contract_no' => $contractNo, 'doc_date' => '2026-08-19', 'currency' => 'USD']);

    foreach ($lines as $index => [$material, $division, $kg]) {
        $order->lines()->create(['line_no' => $index + 1, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => $kg]);
    }

    if ($post) {
        $test->orders->post($order, $test->admin);
    }

    return $order;
}

function draftInput(array $overrides = []): array
{
    return [
        'supplier' => 'YOTO',
        'shipment_ref' => 'INV-001',
        'container_no' => 'TCLU1234567',
        'etd_date' => '2026-11-01',
        'eta_date' => '2026-12-10',
        'lines' => [['contract_no' => 'SLPT260915', 'material' => '0,50 x 460', 'packing_list_kg' => 18000, 'pieces' => 400]],
        ...$overrides,
    ];
}

it('membuat draft kiriman lengkap dari data dokumen sumber', function () {
    GudangServer::actingAs($this->superUser)
        ->tool(BuatDraftKirimanTool::class, draftInput())
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('status', 'draft')
            ->where('supplier', 'YOTO')
            ->where('shipment_ref', 'INV-001')
            ->where('total_packing_list_kg', 18000)
            ->where('warnings', [])
            ->where('lines.0.contract', 'SLPT260915')
            ->where('lines.0.warehouse', 'AA')
            ->where('lines.0.po_open_kg', 20000)
            ->whereType('url', 'string')
            ->etc());

    $shipment = Shipment::with('lines')->sole();

    expect($shipment->isDraft())->toBeTrue()
        ->and($shipment->doc_no)->toStartWith('DRAFT-')
        ->and($shipment->supplier_id)->toBe($this->yoto->id)
        ->and($shipment->container_no)->toBe('TCLU1234567')
        ->and($shipment->eta_date->toDateString())->toBe('2026-12-10')
        ->and($shipment->created_by)->toBe($this->superUser->id)
        ->and($shipment->notes)->toContain('Draft dibuat lewat Claude')
        ->and($shipment->lines)->toHaveCount(1)
        ->and($shipment->lines[0]->material_id)->toBe($this->soft->id)
        ->and($shipment->lines[0]->warehouse_id)->toBe($this->aa->id)
        ->and((float) $shipment->lines[0]->packing_list_kg)->toBe(18000.0)
        ->and($shipment->lines[0]->pieces)->toBe(400);

    expect(AuditLog::where('table_name', 'trx_shipments')->where('record_id', $shipment->id)->where('action', 'create')->exists())->toBeTrue();
});

it('tidak pernah memfinalkan dan tidak mengubah stok', function () {
    GudangServer::actingAs($this->admin)->tool(BuatDraftKirimanTool::class, draftInput())->assertOk();

    expect(Shipment::sole()->isDraft())->toBeTrue()
        ->and(StockLedgerEntry::count())->toBe(0)
        ->and(DB::table('vw_incoming')->count())->toBe(0);
});

it('draft bisa diperiksa lalu difinalkan manusia seperti kiriman biasa', function () {
    GudangServer::actingAs($this->admin)->tool(BuatDraftKirimanTool::class, draftInput())->assertOk();

    $shipment = Shipment::sole();
    $this->orders->post($shipment, $this->admin);

    expect($shipment->fresh()->isPosted())->toBeTrue()
        ->and($shipment->fresh()->doc_no)->not->toStartWith('DRAFT-')
        ->and(DB::table('vw_incoming')->count())->toBe(1);
});

it('memilih baris PO dari bahan, nomor baris, atau divisi, dan boleh mengganti gudang tujuan', function () {
    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftKirimanTool::class, draftInput(['lines' => [
            ['contract_no' => 'slpt260915', 'line_no' => 1, 'packing_list_kg' => 5000],
            ['contract_no' => 'SLPT260915', 'division' => 'AIII', 'packing_list_kg' => 3000, 'warehouse' => 'aa'],
            ['contract_no' => 'SLPT260915', 'material' => '0,6 x 500', 'packing_list_kg' => 1000],
        ]]))
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('total_packing_list_kg', 9000)
            ->where('lines.0.warehouse', 'AA')
            ->where('lines.1.warehouse', 'AA')
            ->where('lines.2.warehouse', 'A3')
            ->etc());

    $lines = Shipment::sole()->lines()->orderBy('id')->get();

    expect($lines->pluck('material_id')->all())->toBe([$this->soft->id, $this->wide->id, $this->wide->id]);
});

it('memberi peringatan, bukan galat, untuk berat melebihi sisa PO, ETA sebelum ETD, dan kontainer ganda', function () {
    $existing = Shipment::create(['supplier_id' => $this->yoto->id, 'shipment_ref' => 'LAMA', 'doc_date' => '2026-10-01', 'container_no' => 'TCLU1234567']);

    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftKirimanTool::class, draftInput(['etd_date' => '2026-12-10', 'eta_date' => '2026-11-01', 'lines' => [
            ['contract_no' => 'SLPT260915', 'material' => '0,50 x 460', 'packing_list_kg' => 25000],
        ]]))
        ->assertOk()
        ->assertSee(['ETA lebih awal dari ETD', 'melebihi sisa PO', 'juga ada di kiriman LAMA']);

    expect(Shipment::count())->toBe(2)->and($existing->exists)->toBeTrue();
});

it('menolak referensi kiriman yang sudah ada supaya tidak terbuat dua kali', function () {
    GudangServer::actingAs($this->admin)->tool(BuatDraftKirimanTool::class, draftInput())->assertOk();

    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftKirimanTool::class, draftInput())
        ->assertHasErrors(['Kiriman dengan referensi INV-001 sudah ada']);

    expect(Shipment::count())->toBe(1);

    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftKirimanTool::class, draftInput(['supplier' => 'ningbo', 'lines' => [['contract_no' => 'SLPT260915', 'packing_list_kg' => 1]]]))
        ->assertHasErrors(['tidak ditemukan untuk NINGBO-JINYI']);
});

it('menolak baris yang tidak bisa dipastikan dan tidak membuat apa pun', function (array $line, string $message) {
    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftKirimanTool::class, draftInput(['lines' => [
            ['contract_no' => 'SLPT260915', 'material' => '0,50 x 460', 'packing_list_kg' => 1000],
            $line,
        ]]))
        ->assertHasErrors([$message]);

    expect(Shipment::count())->toBe(0);
})->with([
    'kontrak tidak ada' => [['contract_no' => 'XXX', 'packing_list_kg' => 100], 'tidak ditemukan untuk YOTO'],
    'kontrak berbaris banyak tanpa pembeda' => [['contract_no' => 'SLPT260915', 'packing_list_kg' => 100], 'ada beberapa. Sebutkan bahan'],
    'bahan tidak ada di kontrak' => [['contract_no' => 'SLPT260915', 'material' => '0,9 x 999', 'packing_list_kg' => 100], 'tidak ditemukan'],
    'nomor baris salah' => [['contract_no' => 'SLPT260915', 'line_no' => 9, 'packing_list_kg' => 100], 'Tidak ada baris PO'],
    'gudang tidak ada' => [['contract_no' => 'SLPT260915', 'line_no' => 1, 'warehouse' => 'ZZ', 'packing_list_kg' => 100], "Gudang 'ZZ' tidak ada"],
    'divisi tidak ada' => [['contract_no' => 'SLPT260915', 'division' => 'XYZ', 'packing_list_kg' => 100], "Divisi 'XYZ' tidak ada"],
    'berat nol' => [['contract_no' => 'SLPT260915', 'line_no' => 1, 'packing_list_kg' => 0], 'lebih dari 0'],
    'berat kosong' => [['contract_no' => 'SLPT260915', 'line_no' => 1], 'berat packing list'],
]);

it('hanya memakai PO yang sudah final', function () {
    shipmentTestOrder($this, 'DRAFTPO', $this->yoto, [[$this->soft, $this->divisionAa, 1000]], post: false);

    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftKirimanTool::class, draftInput(['lines' => [['contract_no' => 'DRAFTPO', 'packing_list_kg' => 100]]]))
        ->assertHasErrors(['PO-nya belum final']);
});

it('menolak input header yang tidak valid', function (array $overrides, string $message) {
    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftKirimanTool::class, draftInput($overrides))
        ->assertHasErrors([$message]);

    expect(Shipment::count())->toBe(0);
})->with([
    'supplier tidak ada' => [['supplier' => 'TOKO X'], "Supplier 'TOKO X' tidak ada"],
    'tanpa referensi' => [['shipment_ref' => ''], 'Referensi kiriman wajib diisi'],
    'format tanggal' => [['eta_date' => '10/12/2026'], 'YYYY-MM-DD'],
    'tanpa baris' => [['lines' => []], 'minimal satu baris'],
    'terlalu banyak baris' => [['lines' => array_fill(0, 201, ['contract_no' => 'SLPT260915', 'packing_list_kg' => 1])], 'Maksimal 200 baris'],
]);

it('hanya terlihat dan bisa dipakai super user dan administrator', function () {
    $user = userWithRole(Role::User);
    $user->givePermissionTo('mcp.use');

    Passport::actingAs($user, ['mcp:use']);
    expect(collect(shipmentToolCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->not->toContain('create_shipment_draft');
    shipmentToolCall('tools/call', ['name' => 'create_shipment_draft', 'arguments' => draftInput()])->assertStatus(400);

    expect(Shipment::count())->toBe(0);

    foreach ([$this->superUser, $this->admin] as $allowed) {
        $allowed->givePermissionTo('mcp.use');
        Passport::actingAs($allowed, ['mcp:use']);

        expect(collect(shipmentToolCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->toContain('create_shipment_draft');
    }
});

it('mencatat panggilan di log MCP dengan seluruh isian', function () {
    Passport::actingAs($this->superUser, ['mcp:use']);
    $this->superUser->givePermissionTo('mcp.use');

    shipmentToolCall('tools/call', ['name' => 'create_shipment_draft', 'arguments' => draftInput()])->assertOk();

    $log = McpLog::sole();

    expect($log->tool)->toBe('create_shipment_draft')
        ->and($log->user_id)->toBe($this->superUser->id)
        ->and($log->status)->toBe('ok')
        ->and($log->arguments['lines'][0]['packing_list_kg'])->toBe(18000)
        ->and($log->result_rows)->toBe(1);
});

it('membatasi 200 draft per jam per pengguna', function () {
    for ($i = 1; $i <= 200; $i++) {
        RateLimiter::hit('mcp-create-shipment:'.$this->admin->id, 3600);
    }

    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftKirimanTool::class, draftInput(['shipment_ref' => 'INV-201']))
        ->assertHasErrors(['Batas 200 draft kiriman per jam']);

    expect(Shipment::count())->toBe(0);
});

it('ditandai sebagai tool tulis dan tidak ada tool tulis lain di luar folder Tulis', function () {
    $definition = (new BuatDraftKirimanTool)->toArray();

    expect($definition['annotations']['readOnlyHint'])->toBeFalse()
        ->and($definition['annotations']['destructiveHint'])->toBeFalse()
        ->and($definition['annotations']['idempotentHint'])->toBeFalse()
        ->and(glob(app_path('Mcp/Tools/Tulis/*.php')))->toHaveCount(7);
});

it('menyimpan nama kapal bila ada dan membiarkannya kosong bila tidak', function () {
    GudangServer::actingAs($this->superUser)
        ->tool(BuatDraftKirimanTool::class, draftInput(['vessel_name' => '  EVER GIVEN  ']))
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json->where('vessel_name', 'EVER GIVEN')->etc());

    GudangServer::actingAs($this->superUser)
        ->tool(BuatDraftKirimanTool::class, draftInput(['shipment_ref' => 'INV-002']))
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json->where('vessel_name', null)->etc());

    expect(Shipment::where('shipment_ref', 'INV-001')->value('vessel_name'))->toBe('EVER GIVEN')
        ->and(Shipment::where('shipment_ref', 'INV-002')->value('vessel_name'))->toBeNull();
});
