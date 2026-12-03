<?php

use App\Enums\Role;
use App\Livewire\Transaksi\ShipmentForm;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\Tulis\BuatDraftKirimanTool;
use App\Mcp\Tools\Tulis\UbahDraftKirimanTool;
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
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/**
 * update_shipment_draft (docs 06): memperbaiki draft kiriman buatan Claude. Hanya draft yang belum
 * pernah disimpan manusia; perubahan bersifat patch dan selalu tercatat di audit.
 */
function updateShipmentCall(string $method, array $params = []): TestResponse
{
    return test()->postJson('/mcp/gudang', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Accept' => 'application/json, text/event-stream']);
}

function updateShipment(object $test, array $arguments, ?User $user = null)
{
    return GudangServer::actingAs($user ?? $test->admin)->tool(UbahDraftKirimanTool::class, ['doc_no' => $test->shipment->doc_no, ...$arguments]);
}

/**
 * @param  list<array{0: Material, 1: Division, 2: float}>  $lines
 */
function updateShipmentOrder(object $test, string $contractNo, array $lines): PurchaseOrder
{
    $order = PurchaseOrder::create(['supplier_id' => $test->yoto->id, 'contract_no' => $contractNo, 'doc_date' => '2026-08-19', 'currency' => 'USD']);

    foreach ($lines as $index => [$material, $division, $kg]) {
        $order->lines()->create(['line_no' => $index + 1, 'division_id' => $division->id, 'material_id' => $material->id, 'ordered_kg' => $kg]);
    }

    app(OrderDocuments::class)->post($order, $test->admin);

    return $order;
}

beforeEach(function () {
    $this->admin = administrator();
    $this->superUser = userWithRole(Role::SuperUser);

    $this->aa = Warehouse::factory()->create(['code' => 'AA']);
    $this->a3 = Warehouse::factory()->create(['code' => 'A3']);
    $this->divisionAa = Division::factory()->create(['code' => 'AA-LOCAL', 'name' => 'AA Local', 'warehouse_id' => $this->aa->id]);
    $this->divisionA3 = Division::factory()->create(['code' => 'AIII', 'name' => 'Aluminium III', 'warehouse_id' => $this->a3->id]);

    $alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $soft = Temper::factory()->create(['code' => 'H0']);
    $this->soft = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);
    $this->wide = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.6, 'diameter_mm' => 500]);

    $this->yoto = Supplier::factory()->create(['code' => 'YOTO', 'name' => 'YOTO']);

    updateShipmentOrder($this, 'SLPT260915', [[$this->soft, $this->divisionAa, 20000], [$this->wide, $this->divisionA3, 10000]]);
    updateShipmentOrder($this, 'SLPT260916', [[$this->soft, $this->divisionAa, 8000]]);

    foreach ([$this->admin, $this->superUser] as $user) {
        RateLimiter::clear('mcp-update-shipment:'.$user->id);
        RateLimiter::clear('mcp-create-shipment:'.$user->id);
    }

    GudangServer::actingAs($this->admin)->tool(BuatDraftKirimanTool::class, [
        'supplier' => 'YOTO',
        'shipment_ref' => 'INV-001',
        'container_no' => 'TCLU1234567',
        'etd_date' => '2026-11-01',
        'eta_date' => '2026-12-10',
        'lines' => [
            ['contract_no' => 'SLPT260915', 'material' => '0,50 x 460', 'packing_list_kg' => 18000, 'pieces' => 400],
            ['contract_no' => 'SLPT260915', 'material' => '0,6 x 500', 'packing_list_kg' => 9000, 'pieces' => 200],
        ],
    ])->assertOk();

    $this->shipment = Shipment::sole();
});

it('mengubah header saja dan membiarkan baris tidak tersentuh', function () {
    $lineIds = $this->shipment->lines()->orderBy('id')->pluck('id')->all();

    updateShipment($this, ['container_no' => 'MSKU7654321', 'bl_no' => 'BL-55', 'eta_date' => '2026-12-20'])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('status', 'draft')
            ->where('container_no', 'MSKU7654321')
            ->where('eta_date', '2026-12-20')
            ->where('total_packing_list_kg', 27000)
            ->has('changes', 3)
            ->etc());

    $shipment = $this->shipment->fresh();

    expect($shipment->container_no)->toBe('MSKU7654321')
        ->and($shipment->bl_no)->toBe('BL-55')
        ->and($shipment->isDraft())->toBeTrue()
        ->and($shipment->mcp_draft)->toBeTrue()
        ->and($shipment->doc_no)->toStartWith('DRAFT-')
        ->and($shipment->lines()->orderBy('id')->pluck('id')->all())->toBe($lineIds);
});

it('mengosongkan isian dengan string kosong dan mempertahankan penanda catatan', function () {
    updateShipment($this, ['container_no' => '', 'notes' => 'Kapal terlambat'])->assertOk();

    $shipment = $this->shipment->fresh();

    expect($shipment->container_no)->toBeNull()
        ->and($shipment->notes)->toContain('Kapal terlambat')
        ->and($shipment->notes)->toContain('Draft dibuat lewat Claude');
});

it('mengubah berat dan jumlah lembar baris tertentu lewat nomor urut', function () {
    $second = $this->shipment->lines()->orderBy('id')->get()[1];

    updateShipment($this, ['update_lines' => [['line_no' => 1, 'packing_list_kg' => 17500, 'pieces' => 390]]])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('total_packing_list_kg', 26500)
            ->where('lines.0.packing_list_kg', 17500)
            ->where('lines.0.pieces', 390)
            ->where('lines.0.line_no', 1)
            ->where('lines.0.warehouse', 'AA')
            ->where('lines.1.packing_list_kg', 9000)
            ->etc());

    $first = $this->shipment->lines()->orderBy('id')->first();

    expect((float) $first->packing_list_kg)->toBe(17500.0)
        ->and($first->pieces)->toBe(390)
        ->and($second->fresh()->updated_at?->equalTo($second->updated_at))->not->toBeFalse()
        ->and((float) $second->fresh()->packing_list_kg)->toBe(9000.0)
        ->and($this->shipment->lines()->count())->toBe(2);
});

it('mengosongkan jumlah lembar lewat null', function () {
    updateShipment($this, ['update_lines' => [['line_no' => 1, 'pieces' => null]]])->assertOk();

    expect($this->shipment->lines()->orderBy('id')->first()->pieces)->toBeNull();
});

it('memindahkan baris ke bahan lain dalam kontrak yang sama dan mengikuti gudang barunya', function () {
    updateShipment($this, ['update_lines' => [['line_no' => 1, 'material' => '0,6 x 500']]])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json->where('lines.0.warehouse', 'A3')->etc());

    $line = $this->shipment->lines()->orderBy('id')->first();

    expect($line->material_id)->toBe($this->wide->id)
        ->and($line->warehouse_id)->toBe($this->a3->id);
});

it('memindahkan baris ke kontrak PO lain', function () {
    updateShipment($this, ['update_lines' => [['line_no' => 2, 'contract_no' => 'SLPT260916', 'material' => '0,50 x 460', 'packing_list_kg' => 7000]]])
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json->where('lines.1.contract', 'SLPT260916')->where('lines.1.po_open_kg', 8000)->etc());

    $line = $this->shipment->lines()->orderBy('id')->get()[1];

    expect($line->material_id)->toBe($this->soft->id)
        ->and($line->poLine->purchaseOrder->contract_no)->toBe('SLPT260916')
        ->and((float) $line->packing_list_kg)->toBe(7000.0);
});

it('mengganti gudang tujuan tanpa mengubah baris PO', function () {
    updateShipment($this, ['update_lines' => [['line_no' => 1, 'warehouse' => 'A3']]])->assertOk();

    $line = $this->shipment->lines()->orderBy('id')->first();

    expect($line->warehouse_id)->toBe($this->a3->id)
        ->and($line->material_id)->toBe($this->soft->id);
});

it('menambah dan menghapus baris', function () {
    updateShipment($this, [
        'remove_line_nos' => [1],
        'add_lines' => [['contract_no' => 'SLPT260916', 'packing_list_kg' => 4000, 'pieces' => 90]],
    ])->assertOk()->assertStructuredContent(fn ($json) => $json
        ->where('total_packing_list_kg', 13000)
        ->where('lines.0.contract', 'SLPT260915')
        ->where('lines.0.line_no', 1)
        ->where('lines.1.contract', 'SLPT260916')
        ->has('changes', 2)
        ->etc());

    expect($this->shipment->lines()->count())->toBe(2);
});

it('mencatat perubahan lama dan baru di audit log', function () {
    updateShipment($this, ['container_no' => 'MSKU7654321', 'update_lines' => [['line_no' => 1, 'packing_list_kg' => 17500]]])->assertOk();

    $header = AuditLog::where('table_name', 'trx_shipments')->where('record_id', $this->shipment->id)->where('action', 'update')->latest('id')->first();
    $line = AuditLog::where('table_name', 'trx_shipment_lines')->where('action', 'update')->latest('id')->first();

    expect($header->old_values['container_no'])->toBe('TCLU1234567')
        ->and($header->new_values['container_no'])->toBe('MSKU7654321')
        ->and($header->user_id)->toBe($this->admin->id)
        ->and((float) $line->new_values['packing_list_kg'])->toBe(17500.0);
});

it('memberi peringatan yang sama seperti saat membuat', function () {
    updateShipment($this, ['eta_date' => '2026-10-01', 'update_lines' => [['line_no' => 1, 'packing_list_kg' => 25000]]])
        ->assertOk()
        ->assertSee(['ETA lebih awal', 'melebihi sisa PO']);
});

it('tidak menghitung kiriman itu sendiri sebagai duplikat kontainer', function () {
    updateShipment($this, ['container_no' => 'TCLU1234567', 'bl_no' => 'BL-1'])->assertOk()->assertStructuredContent(fn ($json) => $json->where('warnings', [])->etc());
});

it('menolak referensi kiriman yang sudah dipakai kiriman lain', function () {
    Shipment::create(['supplier_id' => $this->yoto->id, 'shipment_ref' => 'INV-002', 'doc_date' => '2026-10-01']);

    updateShipment($this, ['shipment_ref' => 'INV-002'])->assertHasErrors(['sudah ada untuk supplier ini']);

    expect($this->shipment->fresh()->shipment_ref)->toBe('INV-001');
});

it('menolak permintaan tanpa perubahan', function () {
    updateShipment($this, [])->assertHasErrors(['Tidak ada perubahan']);
});

it('menolak kiriman yang sudah difinalkan dan tidak mengubah stok', function () {
    app(OrderDocuments::class)->post($this->shipment, $this->admin);

    updateShipment($this, ['container_no' => 'X'])->assertHasErrors(['sudah Final']);

    expect($this->shipment->fresh()->container_no)->toBe('TCLU1234567')
        ->and(StockLedgerEntry::count())->toBe(0);
});

it('menolak nomor draft yang tidak ada', function () {
    GudangServer::actingAs($this->admin)->tool(UbahDraftKirimanTool::class, ['doc_no' => 'DRAFT-TIDAKADA', 'container_no' => 'X'])->assertHasErrors(['tidak ditemukan']);
});

it('menolak draft yang sudah disimpan manusia di ERP dan tidak menimpa koreksinya', function () {
    actingAs($this->admin);

    Livewire::test(ShipmentForm::class, ['document' => $this->shipment->id])
        ->set('header.bl_no', 'BL-MANUAL')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->shipment->fresh()->mcp_draft)->toBeFalse();

    updateShipment($this, ['bl_no' => 'BL-CLAUDE', 'update_lines' => [['line_no' => 1, 'packing_list_kg' => 1]]])
        ->assertHasErrors(['sudah disimpan manusia di ERP']);

    expect($this->shipment->fresh()->bl_no)->toBe('BL-MANUAL')
        ->and((float) $this->shipment->lines()->orderBy('id')->first()->packing_list_kg)->toBe(18000.0);
});

it('menolak draft yang dibuat manusia, bukan Claude', function () {
    $manual = Shipment::create(['supplier_id' => $this->yoto->id, 'shipment_ref' => 'MANUAL-1', 'doc_date' => '2026-10-01']);

    GudangServer::actingAs($this->admin)->tool(UbahDraftKirimanTool::class, ['doc_no' => $manual->doc_no, 'bl_no' => 'X'])
        ->assertHasErrors(['bukan buatan Claude']);
});

it('menolak baris yang tidak bisa dipastikan dan tidak mengubah apa pun', function (array $arguments, string $message) {
    updateShipment($this, ['container_no' => 'MSKU7654321', ...$arguments])->assertHasErrors([$message]);

    expect($this->shipment->fresh()->container_no)->toBe('TCLU1234567')
        ->and($this->shipment->lines()->count())->toBe(2);
})->with([
    'baris tidak ada' => [['update_lines' => [['line_no' => 9, 'packing_list_kg' => 1000]]], 'tidak punya baris nomor 9'],
    'hapus baris tidak ada' => [['remove_line_nos' => [9]], 'tidak punya baris nomor 9'],
    'ubah sekaligus hapus' => [['update_lines' => [['line_no' => 1, 'packing_list_kg' => 1000]], 'remove_line_nos' => [1]], 'diubah sekaligus dihapus'],
    'baris dua kali' => [['update_lines' => [['line_no' => 1, 'packing_list_kg' => 1000], ['line_no' => 1, 'packing_list_kg' => 2000]]], 'muncul dua kali'],
    'hapus semua baris' => [['remove_line_nos' => [1, 2]], 'minimal satu baris'],
    'kontrak tidak ada' => [['update_lines' => [['line_no' => 1, 'contract_no' => 'TIDAK-ADA']]], 'tidak ditemukan'],
    'bahan tidak ada di kontrak' => [['update_lines' => [['line_no' => 1, 'material' => '0,9 x 999']]], 'tidak ditemukan'],
    'kontrak ambigu' => [['update_lines' => [['line_no' => 1, 'division' => 'AIII', 'material' => '0,50 x 460']]], 'Tidak ada baris PO'],
    'gudang tidak ada' => [['update_lines' => [['line_no' => 1, 'warehouse' => 'ZZ']]], "Gudang 'ZZ' tidak ada"],
    'berat nol' => [['update_lines' => [['line_no' => 1, 'packing_list_kg' => 0]]], 'lebih dari 0'],
    'tanpa line_no' => [['update_lines' => [['packing_list_kg' => 100]]], 'wajib menyebut line_no'],
    'baris baru tanpa kontrak' => [['add_lines' => [['packing_list_kg' => 100]]], 'wajib punya nomor kontrak'],
    'baris baru tanpa berat' => [['add_lines' => [['contract_no' => 'SLPT260916']]], 'wajib punya berat'],
]);

it('menolak header yang tidak valid', function (array $arguments, string $message) {
    updateShipment($this, $arguments)->assertHasErrors([$message]);
})->with([
    'referensi dikosongkan' => [['shipment_ref' => ''], 'Referensi kiriman tidak boleh dikosongkan'],
    'format tanggal' => [['eta_date' => '10/12/2026'], 'YYYY-MM-DD'],
    'tanggal dokumen dikosongkan' => [['doc_date' => ''], 'Tanggal dokumen tidak boleh dikosongkan'],
]);

it('hanya terlihat dan bisa dipakai super user dan administrator', function () {
    $user = userWithRole(Role::User);
    $user->givePermissionTo('mcp.use');
    $arguments = ['doc_no' => $this->shipment->doc_no, 'bl_no' => 'X'];

    Passport::actingAs($user, ['mcp:use']);
    expect(collect(updateShipmentCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->not->toContain('update_shipment_draft');
    updateShipmentCall('tools/call', ['name' => 'update_shipment_draft', 'arguments' => $arguments])->assertStatus(400);

    expect($this->shipment->fresh()->bl_no)->toBeNull();

    foreach ([$this->superUser, $this->admin] as $allowed) {
        $allowed->givePermissionTo('mcp.use');
        Passport::actingAs($allowed, ['mcp:use']);

        expect(collect(updateShipmentCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->toContain('update_shipment_draft');
    }
});

it('mencatat panggilan di log MCP dengan seluruh isian', function () {
    $this->superUser->givePermissionTo('mcp.use');
    Passport::actingAs($this->superUser, ['mcp:use']);

    updateShipmentCall('tools/call', ['name' => 'update_shipment_draft', 'arguments' => ['doc_no' => $this->shipment->doc_no, 'bl_no' => 'BL-LOG']])->assertOk();

    $log = McpLog::where('tool', 'update_shipment_draft')->sole();

    expect($log->user_id)->toBe($this->superUser->id)
        ->and(json_encode($log->arguments))->toContain('BL-LOG');
});

it('super user boleh mengubah', function () {
    updateShipment($this, ['bl_no' => 'BL-SU'], $this->superUser)->assertOk();

    expect($this->shipment->fresh()->bl_no)->toBe('BL-SU');
});

it('dibatasi 200 perubahan per jam', function () {
    for ($i = 0; $i < 200; $i++) {
        RateLimiter::hit('mcp-update-shipment:'.$this->admin->id, 3600);
    }

    updateShipment($this, ['bl_no' => 'BL-201'])->assertHasErrors(['Batas 200 perubahan']);
});

it('ditandai sebagai tool tulis', function () {
    $definition = (new UbahDraftKirimanTool)->toArray();

    expect($definition['annotations']['readOnlyHint'])->toBeFalse()
        ->and($definition['annotations']['destructiveHint'])->toBeFalse();
});
