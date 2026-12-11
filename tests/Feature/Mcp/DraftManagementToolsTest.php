<?php

use App\Enums\AdjustmentType;
use App\Enums\Role;
use App\Livewire\Transaksi\PurchaseOrderForm;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\Tulis\BuatDraftKirimanTool;
use App\Mcp\Tools\Tulis\BuatDraftOrderTool;
use App\Mcp\Tools\Tulis\DaftarDraftTool;
use App\Mcp\Tools\Tulis\HapusDraftTool;
use App\Models\Adjustment;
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
use App\Models\Transfer;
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

    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->divisionAa = Division::factory()->create(['code' => 'AA-LOCAL', 'name' => 'AA Local', 'warehouse_id' => $this->aa->id]);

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
            ->where('total_documents', 2)
            ->has('documents', 2)
            ->has('documents.0', fn ($draft) => $draft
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
        ->assertStructuredContentPath('total_documents', 1)
        ->assertStructuredContentPath('documents.0.type', 'purchase_order')
        ->assertStructuredContentPath('documents.0.total_kg', 12000)
        ->assertStructuredContentPath('documents.0.lines', 1);

    GudangServer::actingAs($this->admin)
        ->tool(DaftarDraftTool::class, ['type' => 'shipment'])
        ->assertStructuredContentPath('total_documents', 1)
        ->assertStructuredContentPath('documents.0.total_kg', 9000);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['type' => 'kapal'])->assertHasErrors(["Jenis 'kapal' tidak dikenal"]);
});

it('list_my_drafts tidak menampilkan draft yang sudah disimpan manusia, buatan manusia, atau sudah final', function () {
    saveOrderAsHuman($this);

    PurchaseOrder::create(['supplier_id' => $this->yoto->id, 'contract_no' => 'MANUAL-1', 'doc_date' => '2026-10-02', 'currency' => 'USD']);
    app(OrderDocuments::class)->post($this->shipment->fresh(), $this->admin);

    GudangServer::actingAs($this->admin)
        ->tool(DaftarDraftTool::class, [])
        ->assertStructuredContentPath('total_documents', 0)
        ->assertSee('Tidak ada draft buatan Claude');
});

it('list_my_drafts dengan scope all juga menampilkan draft buatan manusia dan yang sudah disimpan manusia', function () {
    saveOrderAsHuman($this);

    $manual = PurchaseOrder::create(['supplier_id' => $this->yoto->id, 'contract_no' => 'MANUAL-1', 'doc_date' => '2026-10-02', 'currency' => 'USD']);
    $manual->lines()->create(['line_no' => 1, 'division_id' => $this->divisionAa->id, 'material_id' => $this->soft->id, 'ordered_kg' => 4000]);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all'])
        ->assertOk()
        ->assertStructuredContentPath('total_documents', 3)
        ->assertStructuredContentPath('scope', 'all')
        ->assertSee([$this->order->doc_no, $manual->doc_no, $this->shipment->doc_no, 'MANUAL-1', '1 di antaranya masih bisa diubah Claude']);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all', 'type' => 'purchase_order'])
        ->assertStructuredContent(fn ($json) => $json
            ->has('documents', 2, fn ($draft) => $draft->where('origin', 'manual')->where('editable_by_claude', false)->etc())
            ->etc());

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all', 'type' => 'shipment'])
        ->assertStructuredContent(fn ($json) => $json
            ->has('documents', 1, fn ($draft) => $draft->where('origin', 'claude')->where('editable_by_claude', true)->etc())
            ->etc());

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'semua'])->assertHasErrors(["Cakupan 'semua' tidak dikenal"]);
});

function stockDocuments(object $test): array
{
    $a3 = Warehouse::factory()->create(['code' => 'A3']);

    $receipt = draftReceipt($test->aa, $test->soft, 500, '2026-12-01');
    $receipt->update(['delivery_note_no' => 'SJ-77', 'notes' => 'Truk lokal']);

    $issue = draftIssue($test->aa, $test->divisionAa, $test->soft, 120, '2026-12-02');

    $transfer = Transfer::create(['from_warehouse_id' => $test->aa->id, 'to_warehouse_id' => $a3->id, 'doc_date' => '2026-12-03']);
    $transfer->lines()->create(['material_id' => $test->soft->id, 'qty_kg' => 300, 'stock_status' => 'good']);

    $adjustment = Adjustment::create(['warehouse_id' => $test->aa->id, 'doc_date' => '2026-12-04', 'type' => AdjustmentType::StockCount]);
    $adjustment->lines()->create(['material_id' => $test->soft->id, 'stock_status' => 'good', 'system_kg' => 100, 'counted_kg' => 90, 'adjust_kg' => -10, 'reason' => 'Hitung ulang']);

    return compact('receipt', 'issue', 'transfer', 'adjustment');
}

it('list_my_drafts dengan scope all menampilkan penerimaan, pengeluaran, transfer, dan penyesuaian yang hanya bisa dibaca', function () {
    $documents = stockDocuments($this);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, [])
        ->assertStructuredContentPath('total_documents', 2);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['type' => 'receipt'])
        ->assertStructuredContentPath('total_documents', 0)
        ->assertSee('Claude hanya membuat draft order dan kiriman');

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all'])
        ->assertOk()
        ->assertStructuredContentPath('total_documents', 6)
        ->assertSee([$documents['receipt']->doc_no, $documents['issue']->doc_no, $documents['transfer']->doc_no, $documents['adjustment']->doc_no, 'SJ-77', 'AA → A3', 'stock_count']);

    foreach ([['receipt', 'trx.receipts.edit', 500], ['issue', 'trx.issues.edit', 120], ['transfer', 'trx.transfers.edit', 300]] as [$type, $route, $kg]) {
        GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all', 'type' => $type])
            ->assertStructuredContentPath('total_documents', 1)
            ->assertStructuredContentPath('documents.0.type', $type)
            ->assertStructuredContentPath('documents.0.total_kg', $kg)
            ->assertStructuredContentPath('documents.0.origin', 'manual')
            ->assertStructuredContentPath('documents.0.editable_by_claude', false)
            ->assertSee(route($route, ['document' => $documents[$type]->id]));
    }

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all', 'type' => 'adjustment'])
        ->assertStructuredContentPath('documents.0.total_kg', null)
        ->assertStructuredContentPath('documents.0.warehouse', 'AA');
});

it('list_my_drafts menyaring status dokumen final dan batal dengan scope all', function () {
    $documents = stockDocuments($this);
    stockPoster()->post($documents['receipt'], $this->admin);
    $postedNo = $documents['receipt']->fresh()->doc_no;

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all', 'type' => 'receipt'])
        ->assertStructuredContentPath('total_documents', 0);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all', 'type' => 'receipt', 'status' => 'posted'])
        ->assertStructuredContentPath('total_documents', 1)
        ->assertStructuredContentPath('documents.0.status', 'posted')
        ->assertStructuredContentPath('documents.0.doc_no', $postedNo);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all', 'type' => 'receipt', 'status' => 'void'])
        ->assertStructuredContentPath('total_documents', 0);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all', 'status' => 'all'])
        ->assertStructuredContentPath('total_documents', 7);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['scope' => 'all', 'status' => 'batal'])->assertHasErrors(["Status 'batal' tidak dikenal"]);
});

it('list_my_drafts dengan doc_no menampilkan penerimaan, pengeluaran, transfer, dan penyesuaian lengkap', function () {
    $documents = stockDocuments($this);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['doc_no' => $documents['receipt']->doc_no])
        ->assertOk()
        ->assertStructuredContentPath('type', 'receipt')
        ->assertStructuredContentPath('editable_by_claude', false)
        ->assertStructuredContentPath('warehouse', 'AA')
        ->assertStructuredContentPath('delivery_note_no', 'SJ-77')
        ->assertStructuredContentPath('notes', 'Truk lokal')
        ->assertStructuredContentPath('total_received_kg', 500)
        ->assertStructuredContentPath('lines.0.received_kg', 500)
        ->assertStructuredContentPath('lines.0.quality', 'good')
        ->assertSee('hanya bisa dibaca lewat Claude');

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['doc_no' => $documents['issue']->doc_no])
        ->assertStructuredContentPath('type', 'issue')
        ->assertStructuredContentPath('division', 'AA-LOCAL')
        ->assertStructuredContentPath('total_issued_kg', 120)
        ->assertStructuredContentPath('lines.0.issued_kg', 120);

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['doc_no' => $documents['transfer']->doc_no])
        ->assertStructuredContentPath('type', 'transfer')
        ->assertStructuredContentPath('from_warehouse', 'AA')
        ->assertStructuredContentPath('to_warehouse', 'A3')
        ->assertStructuredContentPath('lines.0.qty_kg', 300)
        ->assertStructuredContentPath('lines.0.stock_status', 'good');

    GudangServer::actingAs($this->admin)->tool(DaftarDraftTool::class, ['doc_no' => $documents['adjustment']->doc_no])
        ->assertStructuredContentPath('type', 'adjustment')
        ->assertStructuredContentPath('adjustment_type', 'stock_count')
        ->assertStructuredContentPath('lines.0.system_kg', 100)
        ->assertStructuredContentPath('lines.0.counted_kg', 90)
        ->assertStructuredContentPath('lines.0.adjust_kg', -10)
        ->assertStructuredContentPath('lines.0.reason', 'Hitung ulang');
});

it('delete_draft menolak penerimaan dan dokumen stok lain karena bukan dokumen Claude', function () {
    $documents = stockDocuments($this);

    foreach (['receipt', 'issue', 'transfer', 'adjustment'] as $type) {
        GudangServer::actingAs($this->admin)->tool(HapusDraftTool::class, ['doc_no' => $documents[$type]->doc_no])->assertHasErrors(['tidak ditemukan']);
    }

    expect($documents['receipt']->fresh())->not->toBeNull();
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
