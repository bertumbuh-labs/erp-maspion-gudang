<?php

use App\Enums\Role;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\Tulis\BuatDraftKirimanTool;
use App\Mcp\Tools\Tulis\BuatDraftOrderTool;
use App\Mcp\Tools\Tulis\DaftarDraftTool;
use App\Mcp\Tools\Tulis\HapusDraftTool;
use App\Models\Alloy;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\McpLog;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Shipment;
use App\Models\ShipmentLine;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/**
 * list_my_drafts dan delete_draft (docs 06): melengkapi tool draft. Hanya draft buatan Claude yang belum
 * pernah disimpan manusia yang terdaftar dan boleh dihapus.
 */
function draftToolCall(string $method, array $params = []): TestResponse
{
    return test()->postJson('/mcp/gudang', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Accept' => 'application/json, text/event-stream']);
}

beforeEach(function () {
    $this->admin = administrator();
    $this->superUser = userWithRole(Role::SuperUser);

    $aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->divisionAa = Division::factory()->create(['code' => 'AA-LOCAL', 'name' => 'AA Local', 'warehouse_id' => $aa->id]);

    $alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $soft = Temper::factory()->create(['code' => 'H0']);
    $this->soft = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);

    $this->yoto = Supplier::factory()->create(['code' => 'YOTO', 'name' => 'YOTO', 'currency' => 'USD']);

    foreach ([$this->admin, $this->superUser] as $user) {
        RateLimiter::clear('mcp-delete-draft:'.$user->id);
        RateLimiter::clear('mcp-create-po:'.$user->id);
        RateLimiter::clear('mcp-create-shipment:'.$user->id);
    }

    $posted = PurchaseOrder::create(['supplier_id' => $this->yoto->id, 'contract_no' => 'SLPT260915', 'doc_date' => '2026-08-19', 'currency' => 'USD']);
    $posted->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->soft->id, 'ordered_kg' => 20000]);
    app(OrderDocuments::class)->post($posted, $this->admin);

    GudangServer::actingAs($this->admin)->tool(BuatDraftOrderTool::class, [
        'supplier' => 'YOTO',
        'contract_no' => 'SLPT261001',
        'doc_date' => '2026-10-01',
        'lines' => [['division' => 'AA-LOCAL', 'material' => '0,50 x 460', 'ordered_kg' => 12000, 'unit_price_per_ton' => 2450.5]],
    ])->assertOk();

    GudangServer::actingAs($this->admin)->tool(BuatDraftKirimanTool::class, [
        'supplier' => 'YOTO',
        'shipment_ref' => 'INV-001',
        'container_no' => 'TCLU1234567',
        'eta_date' => '2026-12-10',
        'lines' => [['contract_no' => 'SLPT260915', 'material' => '0,50 x 460', 'packing_list_kg' => 9000, 'pieces' => 200]],
    ])->assertOk();

    $this->order = PurchaseOrder::where('contract_no', 'SLPT261001')->sole();
    $this->shipment = Shipment::sole();
});

function saveOrderAsHuman(object $test): void
{
    actingAs($test->admin);

    Livewire::test(PurchaseOrderForm::class, ['document' => $test->order->id])
        ->set('header.lc_no', 'LC-MANUAL')
        ->call('save')
        ->assertHasNoErrors();
}

it('list_my_drafts mendaftar draft order dan kiriman buatan Claude dengan nomor dan tautannya', function () {
    GudangServer::actingAs($this->admin)
        ->tool(DaftarDraftTool::class, [])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('total_drafts', 2)
            ->has('drafts', 2)
            ->has('drafts.0', fn ($draft) => $draft
                ->whereType('doc_no', 'string')
                ->whereType('url', 'string')
                ->whereType('created_by', 'string')
                ->etc())
            ->etc())
        ->assertSee([$this->order->doc_no, $this->shipment->doc_no, 'SLPT261001', 'INV-001', route('trx.orders.edit', ['document' => $this->order->id]), route('trx.shipments.edit', ['document' => $this->shipment->id])]);
});

it('list_my_drafts menyaring jenis dan menghitung jumlah baris serta beratnya', function () {
    GudangServer::actingAs($this->admin)
        ->tool(DaftarDraftTool::class, ['type' => 'purchase_order'])
        ->assertStructuredContentPath('total_drafts', 1)
        ->assertStructuredContentPath('drafts.0.type', 'purchase_order')
        ->assertStructuredContentPath('drafts.0.total_kg', 12000)
        ->assertStructuredContentPath('drafts.0.lines', 1);

    GudangServer::actingAs($this->admin)
        ->tool(DaftarDraftTool::class, ['type' => 'shipment'])
        ->assertStructuredContentPath('total_drafts', 1)
        ->assertStructuredContentPath('drafts.0.total_kg', 9000);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['type' => 'kapal'])->assertHasErrors(["Jenis 'kapal' tidak dikenal"]);
});

it('list_my_drafts tidak menampilkan draft yang sudah disimpan manusia, buatan manusia, atau sudah final', function () {
    saveOrderAsHuman($this);

    PurchaseOrder::create(['supplier_id' => $this->yoto->id, 'contract_no' => 'MANUAL-1', 'doc_date' => '2026-10-02', 'currency' => 'USD']);
    app(OrderDocuments::class)->post($this->shipment->fresh(), $this->admin);

    GudangServer::actingAs($this->admin)
        ->tool(DaftarDraftTool::class, [])
        ->assertStructuredContentPath('total_drafts', 0)
        ->assertSee('Tidak ada draft buatan Claude');
});

it('list_my_drafts dengan doc_no menampilkan order lengkap dan bisa tidaknya diubah Claude', function () {
    GudangServer::actingAs($this->admin)
        ->tool(DaftarDraftTool::class, ['doc_no' => $this->order->doc_no])
        ->assertOk()
        ->assertStructuredContentPath('type', 'purchase_order')
        ->assertStructuredContentPath('editable_by_claude', true)
        ->assertStructuredContentPath('supplier', 'YOTO')
        ->assertStructuredContentPath('contract_no', 'SLPT261001')
        ->assertStructuredContentPath('total_ordered_kg', 12000)
        ->assertStructuredContentPath('lines.0.division', 'AA-LOCAL')
        ->assertStructuredContentPath('lines.0.ordered_kg', 12000)
        ->assertStructuredContentPath('lines.0.unit_price_per_ton', 2450.5);

    saveOrderAsHuman($this);

    GudangServer::actingAs($this->admin)
        ->tool(DaftarDraftTool::class, ['doc_no' => $this->order->doc_no])
        ->assertStructuredContentPath('editable_by_claude', false)
        ->assertStructuredContentPath('lc_no', 'LC-MANUAL')
        ->assertSee('sudah disimpan manusia');
});

it('list_my_drafts dengan doc_no menampilkan kiriman lengkap dengan kontrak dan gudang tiap baris', function () {
    GudangServer::actingAs($this->admin)
        ->tool(DaftarDraftTool::class, ['doc_no' => $this->shipment->doc_no])
        ->assertOk()
        ->assertStructuredContentPath('type', 'shipment')
        ->assertStructuredContentPath('editable_by_claude', true)
        ->assertStructuredContentPath('shipment_ref', 'INV-001')
        ->assertStructuredContentPath('container_no', 'TCLU1234567')
        ->assertStructuredContentPath('eta_date', '2026-12-10')
        ->assertStructuredContentPath('total_packing_list_kg', 9000)
        ->assertStructuredContentPath('lines.0.contract', 'SLPT260915')
        ->assertStructuredContentPath('lines.0.warehouse', 'AA')
        ->assertStructuredContentPath('lines.0.pieces', 200);
});

it('list_my_drafts menjawab jelas bila nomor tidak ada', function () {
    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['doc_no' => 'DRAFT-TIDAKADA'])->assertHasErrors(['tidak ditemukan']);
});

it('delete_draft menghapus draft order beserta barisnya dan mencatatnya di audit', function () {
    $lineIds = $this->order->lines()->pluck('id')->all();

    GudangServer::actingAs($this->admin)
        ->tool(HapusDraftTool::class, ['doc_no' => $this->order->doc_no])
        ->assertOk()
        ->assertStructuredContentPath('type', 'purchase_order')
        ->assertStructuredContentPath('deleted_lines', 1)
        ->assertSee(['dihapus', $this->order->doc_no]);

    expect(PurchaseOrder::whereKey($this->order->id)->exists())->toBeFalse()
        ->and(PurchaseOrderLine::whereIn('id', $lineIds)->exists())->toBeFalse()
        ->and(PurchaseOrder::where('contract_no', 'SLPT260915')->exists())->toBeTrue()
        ->and(AuditLog::where('table_name', 'trx_purchase_orders')->where('record_id', $this->order->id)->where('action', 'delete')->exists())->toBeTrue()
        ->and(AuditLog::where('table_name', 'trx_purchase_order_lines')->where('record_id', $lineIds[0])->where('action', 'delete')->exists())->toBeTrue();
});

it('delete_draft menghapus draft kiriman beserta barisnya', function () {
    GudangServer::actingAs($this->admin)
        ->tool(HapusDraftTool::class, ['doc_no' => $this->shipment->doc_no])
        ->assertOk()
        ->assertStructuredContentPath('type', 'shipment')
        ->assertStructuredContentPath('reference', 'INV-001');

    expect(Shipment::count())->toBe(0)
        ->and(ShipmentLine::count())->toBe(0)
        ->and(PurchaseOrder::where('contract_no', 'SLPT260915')->exists())->toBeTrue();
});

it('delete_draft membolehkan membuat ulang draft dengan nomor kontrak yang sama', function () {
    GudangServer::actingAs($this->admin)->tool(HapusDraftTool::class, ['doc_no' => $this->order->doc_no])->assertOk();

    GudangServer::actingAs($this->admin)->tool(BuatDraftOrderTool::class, [
        'supplier' => 'YOTO',
        'contract_no' => 'SLPT261001',
        'doc_date' => '2026-10-01',
        'lines' => [['division' => 'AA-LOCAL', 'material' => '0,50 x 460', 'ordered_kg' => 15000]],
    ])->assertOk();

    expect(PurchaseOrder::where('contract_no', 'SLPT261001')->sole()->lines()->sole()->ordered_kg)->toEqual(15000);
});

it('delete_draft menolak draft yang sudah disimpan manusia dan tidak menghapus apa pun', function () {
    saveOrderAsHuman($this);

    GudangServer::actingAs($this->admin)
        ->tool(HapusDraftTool::class, ['doc_no' => $this->order->doc_no])
        ->assertHasErrors(['sudah disimpan manusia di ERP']);

    expect(PurchaseOrder::whereKey($this->order->id)->exists())->toBeTrue()
        ->and($this->order->lines()->count())->toBe(1);
});

it('delete_draft menolak dokumen final dan draft buatan manusia', function () {
    app(OrderDocuments::class)->post($this->shipment->fresh(), $this->admin);
    $finalNo = $this->shipment->fresh()->doc_no;
    $manual = PurchaseOrder::create(['supplier_id' => $this->yoto->id, 'contract_no' => 'MANUAL-1', 'doc_date' => '2026-10-02', 'currency' => 'USD']);

    GudangServer::actingAs($this->admin)->tool(HapusDraftTool::class, ['doc_no' => $finalNo])->assertHasErrors(['sudah Final']);
    GudangServer::actingAs($this->admin)->tool(HapusDraftTool::class, ['doc_no' => $manual->doc_no])->assertHasErrors(['bukan buatan Claude']);
    GudangServer::actingAs($this->admin)->tool(HapusDraftTool::class, ['doc_no' => 'SLPT260915'])->assertHasErrors(['tidak ditemukan']);

    expect(Shipment::count())->toBe(1)->and(PurchaseOrder::whereKey($manual->id)->exists())->toBeTrue();
});

it('delete_draft wajib diisi nomor draft dan menolak nomor yang tidak ada', function () {
    GudangServer::actingAs($this->admin)->tool(HapusDraftTool::class, [])->assertHasErrors(['Nomor draft wajib diisi']);
    GudangServer::actingAs($this->admin)->tool(HapusDraftTool::class, ['doc_no' => 'DRAFT-TIDAKADA'])->assertHasErrors(['tidak ditemukan']);
});

it('kedua tool hanya terlihat dan bisa dipakai super user dan administrator', function () {
    $user = userWithRole(Role::User);
    $user->givePermissionTo('mcp.use');

    Passport::actingAs($user, ['mcp:use']);
    expect(collect(draftToolCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->not->toContain('list_my_drafts', 'delete_draft');
    draftToolCall('tools/call', ['name' => 'delete_draft', 'arguments' => ['doc_no' => $this->order->doc_no]])->assertStatus(400);
    draftToolCall('tools/call', ['name' => 'list_my_drafts', 'arguments' => []])->assertStatus(400);

    expect(PurchaseOrder::whereKey($this->order->id)->exists())->toBeTrue();

    foreach ([$this->superUser, $this->admin] as $allowed) {
        $allowed->givePermissionTo('mcp.use');
        Passport::actingAs($allowed, ['mcp:use']);

        expect(collect(draftToolCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->toContain('list_my_drafts', 'delete_draft');
    }
});

it('super user boleh menghapus dan panggilannya tercatat di log MCP', function () {
    $this->superUser->givePermissionTo('mcp.use');
    Passport::actingAs($this->superUser, ['mcp:use']);

    draftToolCall('tools/call', ['name' => 'delete_draft', 'arguments' => ['doc_no' => $this->order->doc_no]])->assertOk();

    $log = McpLog::where('tool', 'delete_draft')->sole();

    expect(PurchaseOrder::whereKey($this->order->id)->exists())->toBeFalse()
        ->and($log->user_id)->toBe($this->superUser->id)
        ->and(json_encode($log->arguments))->toContain($this->order->doc_no);
});

it('delete_draft dibatasi 20 penghapusan per jam', function () {
    for ($i = 0; $i < 20; $i++) {
        RateLimiter::hit('mcp-delete-draft:'.$this->admin->id, 3600);
    }

    GudangServer::actingAs($this->admin)->tool(HapusDraftTool::class, ['doc_no' => $this->order->doc_no])->assertHasErrors(['Batas 20 penghapusan']);

    expect(PurchaseOrder::whereKey($this->order->id)->exists())->toBeTrue();
});

it('menandai delete_draft sebagai merusak dan list_my_drafts sebagai hanya-baca', function () {
    $delete = (new HapusDraftTool)->toArray()['annotations'];
    $list = (new DaftarDraftTool)->toArray()['annotations'];

    expect($delete['readOnlyHint'])->toBeFalse()
        ->and($delete['destructiveHint'])->toBeTrue()
        ->and($list['readOnlyHint'])->toBeTrue();
});
