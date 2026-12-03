<?php

use App\Enums\Role;
use App\Mcp\Servers\GudangServer;
use App\Mcp\Tools\Tulis\BuatDraftOrderTool;
use App\Models\Alloy;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Material;
use App\Models\McpLog;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Temper;
use App\Models\Warehouse;
use App\Services\Orders\OrderDocuments;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

/**
 * create_purchase_order_draft (docs 06): tool tulis untuk super user dan administrator. Hasilnya selalu draft.
 */
function poToolCall(string $method, array $params = []): TestResponse
{
    return test()->postJson('/mcp/gudang', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], ['Accept' => 'application/json, text/event-stream']);
}

function poDraftInput(array $overrides = []): array
{
    return [
        'supplier' => 'YOTO',
        'contract_no' => 'SLPT261001',
        'doc_date' => '2026-10-01',
        'etd_date' => '2026-11-15',
        'lc_no' => 'LC-77',
        'lines' => [
            ['division' => 'AA-LOCAL', 'material' => '0,50 x 460', 'ordered_kg' => 20000, 'unit_price_per_ton' => 2450.5],
            ['division' => 'AIII', 'material' => '0,6 x 500', 'ordered_kg' => 10000],
        ],
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->admin = administrator();
    $this->superUser = userWithRole(Role::SuperUser);

    $aa = Warehouse::factory()->create(['code' => 'AA']);
    $a3 = Warehouse::factory()->create(['code' => 'A3']);
    $this->divisionAa = Division::factory()->create(['code' => 'AA-LOCAL', 'name' => 'AA Local', 'warehouse_id' => $aa->id]);
    $this->divisionA3 = Division::factory()->create(['code' => 'AIII', 'name' => 'Aluminium III', 'warehouse_id' => $a3->id]);

    $alloy = Alloy::factory()->create(['code' => '1100', 'density' => 2.70]);
    $soft = Temper::factory()->create(['code' => 'H0']);
    $this->soft = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.5, 'diameter_mm' => 460]);
    $this->wide = Material::factory()->create(['alloy_id' => $alloy->id, 'temper_id' => $soft->id, 'thickness_mm' => 0.6, 'diameter_mm' => 500]);

    $this->yoto = Supplier::factory()->create(['code' => 'YOTO', 'name' => 'YOTO', 'currency' => 'USD', 'payment_terms' => 'L/C at sight']);
    Supplier::factory()->create(['code' => 'INTIBUMI', 'name' => 'Intibumi', 'currency' => 'IDR']);

    RateLimiter::clear('mcp-create-po:'.$this->admin->id);
    RateLimiter::clear('mcp-create-po:'.$this->superUser->id);
});

it('membuat draft order lengkap dari data dokumen sumber', function () {
    GudangServer::actingAs($this->superUser)
        ->tool(BuatDraftOrderTool::class, poDraftInput())
        ->assertOk()
        ->assertStructuredContent(fn ($json) => $json
            ->where('status', 'draft')
            ->where('supplier', 'YOTO')
            ->where('contract_no', 'SLPT261001')
            ->where('currency', 'USD')
            ->where('payment_terms', 'L/C at sight')
            ->where('total_ordered_kg', 30000)
            ->where('lines.0.division', 'AA-LOCAL')
            ->where('lines.0.unit_price_per_ton', 2450.5)
            ->where('lines.1.unit_price_per_ton', null)
            ->whereType('url', 'string')
            ->etc());

    $order = PurchaseOrder::with('lines')->sole();

    expect($order->isDraft())->toBeTrue()
        ->and($order->doc_no)->toStartWith('DRAFT-')
        ->and($order->supplier_id)->toBe($this->yoto->id)
        ->and($order->lc_no)->toBe('LC-77')
        ->and($order->etd_date->toDateString())->toBe('2026-11-15')
        ->and($order->created_by)->toBe($this->superUser->id)
        ->and($order->notes)->toContain('Draft dibuat lewat Claude')
        ->and($order->lines->pluck('line_no')->all())->toBe([1, 2])
        ->and($order->lines->pluck('material_id')->all())->toBe([$this->soft->id, $this->wide->id])
        ->and($order->lines->pluck('division_id')->all())->toBe([$this->divisionAa->id, $this->divisionA3->id])
        ->and((float) $order->lines[0]->ordered_kg)->toBe(20000.0)
        ->and((float) $order->lines[0]->unit_price_per_ton)->toBe(2450.5)
        ->and($order->lines[1]->unit_price_per_ton)->toBeNull();

    expect(AuditLog::where('table_name', 'trx_purchase_orders')->where('record_id', $order->id)->where('action', 'create')->exists())->toBeTrue();
});

it('draft bisa difinalkan manusia seperti order biasa', function () {
    GudangServer::actingAs($this->admin)->tool(BuatDraftOrderTool::class, poDraftInput())->assertOk();

    $order = PurchaseOrder::sole();
    app(OrderDocuments::class)->post($order, $this->admin);

    expect($order->fresh()->isPosted())->toBeTrue()->and($order->fresh()->doc_no)->not->toStartWith('DRAFT-');
});

it('memakai mata uang yang ditulis, dan RMB menjadi CNY', function () {
    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftOrderTool::class, poDraftInput(['currency' => 'rmb']))
        ->assertOk()
        ->assertSee('berbeda dari mata uang default supplier');

    expect(PurchaseOrder::sole()->currency)->toBe('CNY');
});

it('memberi peringatan untuk harga kosong, jumlah tampak ton, harga tampak per kg, dan ETD sebelum tanggal order', function () {
    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftOrderTool::class, poDraftInput(['etd_date' => '2026-09-01', 'lines' => [
            ['division' => 'AA-LOCAL', 'material' => '0,50 x 460', 'ordered_kg' => 20, 'unit_price_per_ton' => 2.4],
            ['division' => 'AA-LOCAL', 'material' => '0,50 x 460', 'ordered_kg' => 5000],
        ]]))
        ->assertOk()
        ->assertSee(['ETD lebih awal', 'bukan ton', 'bukan per kg', 'harga per ton belum diisi', 'bahan dan divisi yang sama']);

    expect(PurchaseOrder::sole()->lines)->toHaveCount(2);
});

it('menolak nomor kontrak yang sudah ada untuk supplier yang sama', function () {
    GudangServer::actingAs($this->admin)->tool(BuatDraftOrderTool::class, poDraftInput())->assertOk();

    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftOrderTool::class, poDraftInput())
        ->assertHasErrors(['Kontrak SLPT261001 sudah ada']);

    expect(PurchaseOrder::count())->toBe(1);

    GudangServer::actingAs($this->admin)->tool(BuatDraftOrderTool::class, poDraftInput(['supplier' => 'intibumi']))->assertOk();

    expect(PurchaseOrder::count())->toBe(2);
});

it('menolak baris yang tidak bisa dipastikan dan tidak membuat apa pun', function (array $line, string $message) {
    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftOrderTool::class, poDraftInput(['lines' => [
            ['division' => 'AA-LOCAL', 'material' => '0,50 x 460', 'ordered_kg' => 1000],
            $line,
        ]]))
        ->assertHasErrors([$message]);

    expect(PurchaseOrder::count())->toBe(0);
})->with([
    'divisi tidak ada' => [['division' => 'XYZ', 'material' => '0,50 x 460', 'ordered_kg' => 100], "Divisi 'XYZ' tidak ada"],
    'tanpa divisi' => [['material' => '0,50 x 460', 'ordered_kg' => 100], 'wajib punya divisi'],
    'bahan tidak ada' => [['division' => 'AIII', 'material' => '0,9 x 999', 'ordered_kg' => 100], 'tidak ditemukan'],
    'tanpa bahan' => [['division' => 'AIII', 'ordered_kg' => 100], 'wajib punya bahan'],
    'jumlah nol' => [['division' => 'AIII', 'material' => '0,50 x 460', 'ordered_kg' => 0], 'lebih dari 0'],
    'tanpa jumlah' => [['division' => 'AIII', 'material' => '0,50 x 460'], 'wajib punya jumlah'],
    'harga negatif' => [['division' => 'AIII', 'material' => '0,50 x 460', 'ordered_kg' => 100, 'unit_price_per_ton' => -1], 'Harga per ton tidak boleh negatif'],
]);

it('menolak input header yang tidak valid', function (array $overrides, string $message) {
    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftOrderTool::class, poDraftInput($overrides))
        ->assertHasErrors([$message]);

    expect(PurchaseOrder::count())->toBe(0);
})->with([
    'supplier tidak ada' => [['supplier' => 'TOKO X'], "Supplier 'TOKO X' tidak ada"],
    'tanpa nomor kontrak' => [['contract_no' => ''], 'Nomor kontrak wajib diisi'],
    'mata uang salah' => [['currency' => 'EUR'], 'USD, CNY'],
    'format tanggal' => [['etd_date' => '15/11/2026'], 'YYYY-MM-DD'],
    'tanpa baris' => [['lines' => []], 'minimal satu baris'],
    'terlalu banyak baris' => [['lines' => array_fill(0, 201, ['division' => 'AIII', 'material' => '0,50 x 460', 'ordered_kg' => 1])], 'Maksimal 200 baris'],
]);

it('hanya terlihat dan bisa dipakai super user dan administrator', function () {
    $user = userWithRole(Role::User);
    $user->givePermissionTo('mcp.use');

    Passport::actingAs($user, ['mcp:use']);
    expect(collect(poToolCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->not->toContain('create_purchase_order_draft');
    poToolCall('tools/call', ['name' => 'create_purchase_order_draft', 'arguments' => poDraftInput()])->assertStatus(400);

    expect(PurchaseOrder::count())->toBe(0);

    foreach ([$this->superUser, $this->admin] as $allowed) {
        $allowed->givePermissionTo('mcp.use');
        Passport::actingAs($allowed, ['mcp:use']);

        expect(collect(poToolCall('tools/list')->assertOk()->json('result.tools'))->pluck('name'))->toContain('create_purchase_order_draft');
    }
});

it('mencatat panggilan di log MCP dengan seluruh isian', function () {
    Passport::actingAs($this->superUser, ['mcp:use']);
    $this->superUser->givePermissionTo('mcp.use');

    poToolCall('tools/call', ['name' => 'create_purchase_order_draft', 'arguments' => poDraftInput()])->assertOk();

    $log = McpLog::sole();

    expect($log->tool)->toBe('create_purchase_order_draft')
        ->and($log->user_id)->toBe($this->superUser->id)
        ->and($log->status)->toBe('ok')
        ->and($log->arguments['lines'][0]['ordered_kg'])->toBe(20000);
});

it('membatasi 200 draft per jam per pengguna', function () {
    for ($i = 1; $i <= 200; $i++) {
        RateLimiter::hit('mcp-create-po:'.$this->admin->id, 3600);
    }

    GudangServer::actingAs($this->admin)
        ->tool(BuatDraftOrderTool::class, poDraftInput(['contract_no' => 'K-201']))
        ->assertHasErrors(['Batas 200 draft order per jam']);

    expect(PurchaseOrder::count())->toBe(0);
});

it('ditandai sebagai tool tulis', function () {
    $definition = (new BuatDraftOrderTool)->toArray();

    expect($definition['annotations']['readOnlyHint'])->toBeFalse()
        ->and($definition['annotations']['destructiveHint'])->toBeFalse()
        ->and($definition['annotations']['idempotentHint'])->toBeFalse();
});
